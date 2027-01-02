/* تسعير RFQ: رفع الملف ← تحليله وترشيح الشركات لكل بند ← معاينة رسالة مستقلة لكل شركة ← الإرسال */
(function () {
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  var d = document.getElementById('vd-rfq'), b = document.getElementById('vd-rfq-btn'); if (!d || !b) return;
  var V = window.VD || {}, R = V.R || {}, T = function (k) { return R[k] || k; };
  var $ = function (id) { return document.getElementById(id); };
  var f = $('rfq-file'), drop = $('rfq-drop'), ch = $('rfq-chosen'), fn = $('rfq-fn'), nx = $('rfq-next'), up = $('rfq-up'), res = $('rfq-res'), back = $('rfq-back');
  var esc = function (x) { return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var kb = function (n) { return Math.max(1, Math.round((n || 0) / 1024)) + ' KB'; };
  b.addEventListener('click', function () { d.showModal(); });
  d.querySelectorAll('[data-rfq-close]').forEach(function (x) { x.addEventListener('click', function () { if (f) away(); else d.close(); }); });
  if (!f) return;
  var J = null, sel = {}, step = 'up', G = null, C = {}, order = [], senders = {}, links = {}, rid = 0, plan = [], sendWith = '', busy = false, did = 0, dT = null, gen = 0, sq = Promise.resolve();
  var EN = document.documentElement.lang === 'en';
  var nItems = function (n) { return vdN(n, 'item'); };
  var nMsgs = function (n) { return EN ? n + (n === 1 ? ' email ready' : ' emails ready') : n + ' ' + (n >= 3 && n <= 10 ? 'رسائل جاهزة' : 'رسالة جاهزة'); };
  var nCos = function (n) { return vdN(n, 'co'); };
  /* مؤشر الخطوات أعلى النافذة */
  var hd = d.querySelector('.rfq-hd'), sub = hd && hd.querySelector('p'), sub0 = sub ? sub.textContent : '';
  var SUBS = [sub0, T('اختر لكل بند الشركات التي سيصلها الطلب.'), T('راجع رسالة كل شركة قبل الإرسال.'), T('نرسل لكل شركة رسالتها المستقلة.')];
  var stp = document.createElement('ol'); stp.className = 'rfq-steps'; stp.innerHTML = [T('رفع الملف'), T('البنود والشركات'), T('مراجعة الرسائل'), T('الإرسال')].map(function (x, k) { return '<li data-s="' + k + '"><span>' + (k + 1) + '</span><b>' + esc(x) + '</b></li>'; }).join('');
  if (hd) hd.insertAdjacentElement('afterend', stp);
  /* حركة الانتقال بين الخطوات: الاتجاه حسب التقدم أو الرجوع */
  var stK = 0, stT = null;
  function moveTo(k) { if (k === stK) return; d.classList.remove('rfq-fwd', 'rfq-bwd'); void d.offsetWidth; d.classList.add(k > stK ? 'rfq-fwd' : 'rfq-bwd'); stK = k; clearTimeout(stT); stT = setTimeout(function () { d.classList.remove('rfq-fwd', 'rfq-bwd'); }, 900); }
  function setStep(k, done) { moveTo(k); stp.querySelectorAll('li').forEach(function (li, i) { li.classList.toggle('on', i === k && !done); li.classList.toggle('ok', !!(i < k || (done && i === k))); }); if (sub) sub.textContent = SUBS[k] || sub0; }
  setStep(0);
  stp.addEventListener('click', function (e) { var li = e.target.closest('li.ok'); if (!li || busy || step === 'end' || step === 'sending') return; var k = +li.dataset.s;
    if (k === 1 && step === 'prep') drawItems(); else if (k === 0 && (step === 'items' || step === 'prep')) vdAsk(T('يُحفظ هذا الطلب مسودة في «التسعيرات السابقة» لتكمله متى شئت. هل تبدأ طلبًا جديدًا؟'), { ok: T('طلب جديد') }).then(function (ok) { if (ok) reset(); }); });
  var dst = document.createElement('span'); dst.className = 'rfq-dst'; dst.hidden = true; dst.setAttribute('role', 'status'); var dfail = false, dtry = null;
  var meta = document.createElement('span'); meta.className = 'rfq-meta'; nx.parentNode.insertBefore(meta, nx.parentNode.firstChild); nx.parentNode.insertBefore(dst, meta.nextSibling);
  dst.addEventListener('click', function (e) { if (e.target.closest('button')) dsave(true); });
  function dstat(s) { dfail = s === 'bad'; clearTimeout(dtry); dst.hidden = !s; dst.className = 'rfq-dst ' + s; dst.innerHTML = s === 'ok' ? '✓ ' + esc(T('حُفظت المسودة')) : s === 'busy' ? esc(T('نحفظ المسودة…')) : s === 'bad' ? esc(T('تعذّر حفظ المسودة')) + ' <button type="button">' + esc(T('أعد المحاولة')) + '</button>' : ''; if (dfail) dtry = setTimeout(function () { dsave(true); }, 6000); }
  function away() { if (busy) return; if (!dfail) return d.close(); vdAsk(T('آخر تعديلاتك على المسودة لم تُحفظ لتعذّر الاتصال. هل تغلق وتفقدها؟'), { ok: T('أغلق دون حفظ'), danger: true }).then(function (ok) { if (ok) d.close(); }); }
  d.addEventListener('cancel', function (e) { if (e.target === d && (busy || dfail)) { e.preventDefault(); away(); } });
  window.addEventListener('beforeunload', function (e) { if (busy) { e.preventDefault(); e.returnValue = ''; } });
  var go = document.createElement('button'); go.type = 'button'; go.className = 'btn-primary'; go.hidden = true; nx.parentNode.appendChild(go);
  var picker = document.createElement('input'); picker.type = 'file'; picker.hidden = true; d.appendChild(picker); var pickFor = null;
  function post(o, file) { var fd = new FormData(); fd.append('_csrf', V.csrf); Object.keys(o).forEach(function (k) { [].concat(o[k]).forEach(function (v) { fd.append(Array.isArray(o[k]) ? k + '[]' : k, v); }); }); if (file) fd.append('file', file);
    return fetch(V.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': V.csrf } }).then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { /* صفحة خطأ من الخادم بدل JSON */ throw new Error(r.status === 413 ? T('حجم الملف أكبر من المسموح على الخادم.') : r.status >= 500 ? T('تعذّر الاتصال بالخادم مؤقتًا. أعد المحاولة بعد قليل.') : r.status === 401 ? T('انتهت جلستك، سجّل الدخول مرة أخرى للمتابعة.') : T('حدثت مشكلة.')); } }); }); }
  function pick(file) { if (!file) return; var dt = new DataTransfer(); dt.items.add(file); f.files = dt.files; fn.textContent = file.name + ' · ' + kb(file.size); drop.hidden = true; ch.hidden = false; nx.disabled = false; }
  var cls = d.querySelector('.rfq-ft [data-rfq-close]'), cls0 = cls ? cls.textContent : '';
  function reset() { if (did) dsave(true); did = 0; dstat(''); gen++; clearInterval(pT); pT0 = 0; /* أي تحليل أو تحميل جارٍ لطلب سابق يُهمَل */ if (cls) cls.textContent = cls0; R0 = {}; errMsg = ''; f.value = ''; drop.hidden = false; ch.hidden = true; nx.disabled = true; nx.hidden = false; go.hidden = true; up.hidden = false; res.hidden = true; res.innerHTML = ''; back.hidden = true; back.disabled = false; d.classList.remove('rfq-wide'); J = null; sel = {}; C = {}; G = null; step = 'up'; rid = 0; plan = []; meta.textContent = ''; setStep(0); }
  f.addEventListener('change', function () { pick(f.files[0]); });
  ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('on'); }); });
  ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('on'); }); });
  drop.addEventListener('drop', function (e) { pick(e.dataTransfer.files[0]); });
  drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); f.click(); } });
  $('rfq-clear').addEventListener('click', reset);
  back.addEventListener('click', function () { if (step === 'prep') return drawItems(); if (step === 'items') return vdAsk(T('يُحفظ هذا الطلب مسودة في «التسعيرات السابقة» لتكمله متى شئت. هل تبدأ طلبًا جديدًا؟'), { ok: T('طلب جديد') }).then(function (ok) { if (ok) reset(); }); reset(); });
  d.addEventListener('close', function () { if (step === 'end') return reset(); if (did && did === mine0 && J === J0 && step === 'items' && !full()) { var e0 = did; did = mine0 = 0; clearTimeout(dT); dstat(''); sq = sq.then(function () { return post({ action: 'rfq_del', id: e0 }); }).catch(function () {}); return; } dsave(true); });
  function loading(t, sub) { res.innerHTML = '<div class="rfq-load"><span class="rfq-spin"></span><b>' + esc(t) + '</b>' + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</div>'; }
  /* المسودة: كل ملف يُرفع يُحفظ في «التسعيرات السابقة» عند الخطوة التي وقف عندها المستخدم، ويكمل منها لاحقًا */
  function snap() { var j = JSON.parse(JSON.stringify(J)); j.items = (j.items || []).filter(function (it) { return !(it.fresh && !String(it.item || '').trim()); }); j.items.forEach(function (it) { delete it.edit; delete it.fresh; delete it.esv; delete it.busy; });
    var c = JSON.parse(JSON.stringify(C)); Object.keys(c).forEach(function (k) { if (!c[k] || typeof c[k] !== 'object') return void delete c[k]; delete c[k].edk; (c[k].extra || []).forEach(function (x) { delete x.edit; }); });
    return { J: j, sel: sel, C: c, G: G, order: order }; }
  var rv = {}, bad = 0, lastS = {}; // آخر حالة وصلت الخادم لكل مسودة: ضغطة لا تغيّر شيئًا لا ترسل حفظًا
  function sig(o) { return o.step + '|' + o.title + '|' + o.client + '|' + o.deadline + '|' + o.state; }
  /* الطلب اليدوي: المسودة تُنشأ مع أول محتوى يُكتب، وتُحذف إن أُغلقت النافذة وقد أصبحت فارغة */
  var J0 = null, mk0 = false, pend = null, mine0 = 0;
  function full() { return !!(J.title || J.client || J.deadline || J.items.some(function (it) { return String(it.item || '').trim() || String(it.qty || '').trim() || String(it.spec || '').trim(); }) || [].some.call(res.querySelectorAll('[data-ef]'), function (x) { return String(x.value || '').trim(); })); }
  function pay() { return { action: 'rfq_dsave', step: step, state: JSON.stringify(snap()), title: J.title || '', client: J.client || '', deadline: J.deadline || '' }; }
  function mkDraft() { var j0 = J; if (mk0) { pend = pay(); return; } mk0 = true; pend = pay();
    post({ action: 'rfq_dnew' }).then(function (r) { mk0 = false; if (!r || !r.ok) throw 0; if (J === j0 && !did) { did = mine0 = r.id; rv[did] = r.rev || ''; dsave(true); return; } pend.id = r.id; pend.rev = r.rev || ''; return post(pend); }).catch(function () { mk0 = false; if (J === j0) dstat('bad'); }); }
  function dsave(now) { if (!did && J && J === J0 && !busy && ['items', 'prep'].indexOf(step) >= 0 && full()) return mkDraft(); if (!did || !J || busy || ['items', 'prep'].indexOf(step) < 0) return; clearTimeout(dT); var id = did;
    var go1 = function () { if (!J || did !== id) return; var o = { action: 'rfq_dsave', id: id, step: step, state: JSON.stringify(snap()), title: J.title || '', client: J.client || '', deadline: J.deadline || '' }, sg = sig(o); if (lastS[id] === sg) return; lastS[id] = sg;
      /* الحفظ بالدور: كل حفظ يحمل رقم النسخة التي عاد بها ما قبله، فلا يمحو تعديل نافذة أخرى */
      sq = sq.then(function () { if (bad === id) return; o.rev = rv[id] || ''; if (did === id) dstat('busy'); return post(o).then(function (j) { if (j && j.ok) { rv[id] = j.rev; if (did === id) dstat('ok'); return; } if (j && (j.conflict || j.gone)) { if (did === id) dstat(''); if (did === id && !busy) { bad = id; fail(j.error); } return; } throw 0; }); }).catch(function () { if (lastS[id] === sg) lastS[id] = ''; if (did === id) dstat('bad'); else if (window.fxToast) fxToast(T('تعذّر حفظ المسودة'), 'error'); }); };
    if (now) go1(); else dT = setTimeout(go1, 1200); }
  ['input', 'change', 'click'].forEach(function (ev) { res.addEventListener(ev, function () { setTimeout(function () { dsave(); }, 0); }); });
  window.vdRfqResume = function (id) {
    if (busy) return; reset(); if (!d.open) d.showModal(); up.hidden = true; res.hidden = false; nx.hidden = true; d.classList.add('rfq-wide'); setStep(1); loading(T('نفتح المسودة…'), ''); var tries = 0, g0 = gen;
    (function ld() { if (g0 !== gen) return; post({ action: 'rfq_dload', id: id }).then(function (j) { if (g0 !== gen) return;
      if (!j || !j.ok) throw new Error((j && j.error) || T('حدثت مشكلة.'));
      if (j.step === 'analyzing') { prog(j.p, j.file, j.el); if (++tries < 120) return void setTimeout(ld, 3000); throw new Error(T('تعذّر تحليل الملف.')); }
      var st = j.state || {}; did = j.id; rv[did] = j.rev || ''; bad = 0;
      if (!st.J || !st.J.items) { var f0 = st.J || {}; /* التحليل تعذّر: نكمل يدويًا والملف مرفق */
        J = { o: { title: '', client: '', deadline: '' }, title: '', client: '', deadline: '', file: f0.file || '', tok: f0.tok || '', size: f0.size || 0, nv: 0, items: [{ item: '', qty: '', spec: '', services: [], vendors: [], edit: true, fresh: true }] }; sel = {}; drawItems(); fail((st.err ? st.err + ' ' : '') + T('أعد تحليل الملف، أو أدخل البنود يدويًا.'), f0.tok && !(j.missing || {})[f0.tok] ? j.id : 0); return; }
      J = st.J; sel = st.sel || {}; C = st.C || {}; G = st.G || null; order = st.order || [];
      var mx = 0; JSON.stringify(st).replace(/"(?:uid|k)":"[ix](\d+)"/g, function (_, n) { mx = Math.max(mx, +n); }); uidN = Math.max(uidN, mx);
      var miss = j.missing || {}, mk = Object.keys(miss), gone = function (a) { return !miss[a.tok]; };
      if (mk.length) { if (G) G.atts = (G.atts || []).filter(gone); Object.keys(C).forEach(function (k) { C[k].own = (C[k].own || []).filter(gone); }); if (miss[J.tok]) J.tok = ''; }
      var blank = !(J.items || []).length; if (blank) J.items = [{ item: '', qty: '', spec: '', services: [], vendors: [], edit: true, fresh: true }];
      if (J.dl0 == null) preselect();
      if (j.step === 'prep' && G) { nx.hidden = true; go.hidden = false; back.hidden = false; back.disabled = false; prep(); } else drawItems();
      if (blank && J.tok) fail(T('لم تُستخرج بنود من هذا الملف بعد. أعد تحليل الملف، أو أدخل البنود يدويًا.'), j.id);
      if (mk.length) setTimeout(function () { fail(T('بعض الملفات المرفقة لم تعد متاحة فأُزيلت:') + ' ' + mk.map(function (k) { return miss[k]; }).join('، ')); }, 0);
    }).catch(function (e) { if (g0 !== gen) return; res.innerHTML = '<div class="rfq-err">' + esc(e.message || T('حدثت مشكلة.')) + '</div>'; back.hidden = false; back.disabled = false; back.textContent = T('طلب جديد'); }); })();
  };
  /* شاشة التحليل الحية: ما وجدناه في الملف خطوة بخطوة بدل الانتظار الصامت */
  var pT = null, pT0 = 0;
  function prog(p, fn, el) {
    if (el != null) pT0 = Date.now() - el * 1000; else if (!pT0) pT0 = Date.now();
    var mm = function (x) { x = Math.max(0, Math.round(x)); return Math.floor(x / 60) + ':' + ('0' + x % 60).slice(-2); }, n = function (v) { return (+v || 0).toLocaleString('en-US'); };
    var li = function (st, t, body) { return '<li class="rfq-pg-' + st + '"><span class="rfq-pg-i"></span><div><b>' + esc(t) + '</b>' + (body || '') + '</div></li>'; };
    var chips = function (a, c) { return '<div class="rfq-pg-chips">' + a.map(function (x) { return '<span class="' + c + '" dir="auto">' + esc(x) + '</span>'; }).join('') + '</div>'; };
    var h = '<div class="rfq-pg"><div class="rfq-pg-h"><span class="rfq-spin"></span><div><b>' + esc(T('نحلّل طلب التسعير')) + '</b><small dir="auto">' + esc(fn || '') + '</small></div><span class="rfq-pg-t" dir="ltr">' + mm((Date.now() - pT0) / 1000) + '</span></div><ol>' + li('done', T('رُفع الملف'));
    if (!p || p.ph === 'read') h += li('on', T('نقرأ نص الملف…'));
    else {
      h += li('done', T('قرأنا الملف'), '<small><bdi>' + n(p.chars) + '</bdi> ' + esc(T('حرف')) + ' · <bdi>' + n(p.words) + '</bdi> ' + esc(T('كلمة')) + '</small>');
      var b = p.nv ? '<small>' + esc(T('موردون من سجلّك مذكورون بالاسم:')) + ' <bdi>' + p.nv + '</bdi></small>' + chips(p.vendors || [], 'v') : '<small>' + esc(T('لم يُذكر أيّ من مورديك بالاسم، وسنرشّحهم حسب الخدمات.')) + '</small>';
      if (p.ns) b += '<small>' + esc(T('خدمات من قاعدة المعرفة وردت في الملف:')) + ' <bdi>' + p.ns + '</bdi></small>' + chips(p.services || [], 's');
      if (p.dates && p.dates.length) b += '<small>' + esc(T('تواريخ في الملف (قد يكون بينها آخر موعد):')) + '</small>' + chips(p.dates, 'd');
      h += li('done', T('قراءة سريعة لمحتوى الملف'), b);
      if (p.heads && p.heads.length) h += li('done', T('أقسام وعناوين في الملف'), '<ul class="rfq-pg-heads">' + p.heads.map(function (x) { return '<li dir="auto">' + esc(x) + '</li>'; }).join('') + '</ul>');
      h += li('on', T('الذكاء الاصطناعي يستخرج البنود ويرشّح الموردين لكل بند…'), '<small>' + esc(T('أرسلنا الملف لعدة نماذج في الوقت نفسه، ونأخذ أول إجابة صحيحة. يمكنك إغلاق النافذة، والنتيجة تُحفظ مسودة في «التسعيرات السابقة».')) + '</small>');
    }
    res.innerHTML = h + li('wait', T('مراجعة البنود واختيار الشركات')) + '</ol></div>';
    clearInterval(pT); pT = setInterval(function () { var e = res.querySelector('.rfq-pg-t'); if (!e) { clearInterval(pT); pT0 = 0; return; } e.textContent = mm((Date.now() - pT0) / 1000); }, 1000);
  }
  /* إعادة تحليل ملف المسودة نفسه دون رفعه من جديد */
  function reBtn(id) { return id ? '<button type="button" class="rfq-re" data-rean="' + id + '">↻ ' + esc(T('أعد تحليل الملف')) + '</button>' : ''; }
  res.addEventListener('click', function (e) { var b = e.target.closest('[data-rean]'); if (!b) return; var id = +b.dataset.rean, g0 = gen;
    var has = J && step === 'items' && (J.items || []).some(function (x) { return String(x.item || '').trim(); });
    (has ? window.vdAsk(T('سيحلّ التحليل الجديد محل البنود التي أدخلتها. هل تتابع؟'), { ok: T('أعد التحليل') }) : Promise.resolve(true)).then(function (y) { if (!y || g0 !== gen) return; b.disabled = true;
      post({ action: 'rfq_reanalyze', id: id }).then(function (r) { if (g0 !== gen) return; if (!r || !r.ok) throw new Error((r && r.error) || T('حدثت مشكلة.')); clearTimeout(dT); did = 0; window.vdRfqResume(id); }).catch(function (x) { if (g0 !== gen) return; b.disabled = false; fail(x.message); }); }); });
  function fail(m, id) { var x = res.querySelector('.rfq-err.tmp'); if (x) x.remove(); res.insertAdjacentHTML('afterbegin', '<div class="rfq-err tmp">' + esc(m) + reBtn(id) + '</div>'); res.scrollTop = 0; }
  var ST = { active: ['rfq-st-a', 'نتعامل معهم'], potential: ['rfq-st-p', 'محتمل'] };
  function chosen() { var c = {}; Object.keys(sel).forEach(function (k) { Object.keys(sel[k]).forEach(function (v) { if (sel[k][v]) c[v] = 1; }); }); return Object.keys(c).map(Number); }
  function reachOf() { var m = {}; (J ? J.items : []).forEach(function (it) { it.vendors.forEach(function (v) { m[v.id] = v.reach; (v.dists || []).forEach(function (x) { m[x.id] = x.reach; }); }); }); return m; }
  function picked(u) { return Object.keys(sel[u] || {}).filter(function (k) { return sel[u][k]; }).length; }
  var uidN = 0, byU = function (u) { return J.items.filter(function (x) { return x.uid === u; })[0]; };
  function stamp() { J.items.forEach(function (it) { if (!it.uid) it.uid = 'i' + (++uidN); it.vendors = it.vendors || []; it.services = it.services || []; }); }
  /* آخر موعد: تاريخ ISO إن أمكن، ليعمل في السجل والتذكير */
  function iso(s2) { if (!s2) return ''; var m = String(s2).match(/(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})|(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})/); if (!m) return '';
    var y = m[1] || m[6], mo = m[2] || m[5], dd = m[3] || m[4]; return y + '-' + ('0' + mo).slice(-2) + '-' + ('0' + dd).slice(-2); }
  var iso0 = iso; iso = function (s2) { var r = iso0(s2); if (r || !s2 || !/\b(19|20)\d{2}\b/.test(String(s2))) return r; var t = Date.parse(String(s2).replace(/(\d)(st|nd|rd|th)\b/g, '$1')); if (isNaN(t)) return ''; var x = new Date(t); return x.getFullYear() + '-' + ('0' + (x.getMonth() + 1)).slice(-2) + '-' + ('0' + x.getDate()).slice(-2); };
  /* ملخص جانبي: الشركات المختارة وما يُطلب من كل منها */
  function selDraw(rm) { var bx = $('rfq-sel'); if (!bx || !J) return; var m = {}, l = [], was = {}, first = !bx.firstChild; bx.querySelectorAll('[data-unsel]').forEach(function (x) { was[x.dataset.unsel] = 1; });
    J.items.forEach(function (it, k) { var add = function (v) { if (!(sel[it.uid] || {})[v.id]) return; if (!m[v.id]) l.push(m[v.id] = { id: v.id, name: v.name, domain: v.domain || '', it: [] }); if (m[v.id].it.indexOf(k + 1) < 0) m[v.id].it.push(k + 1); }; it.vendors.forEach(function (v) { add(v); (v.dists || []).forEach(add); }); });
    bx.innerHTML = '<h3>' + esc(T('الشركات المختارة')) + ' <small' + (first || Object.keys(was).length === l.length ? '' : ' class="bump"') + '>' + l.length + '</small></h3>' + (l.length ? '<ul>' + l.map(function (c) { return '<li class="' + (rm[c.id] ? '' : 'no') + (first || was[c.id] ? '' : ' new') + '"><span class="mk-av">' + esc(String(c.name).charAt(0).toUpperCase()) + (window.vdLs ? window.vdLs.lgo(c) : '') + '</span><span><b><bdi>' + esc(c.name) + '</bdi></b><small>' + esc(T('البنود')) + ': <bdi dir="ltr">' + c.it.join(', ') + '</bdi>' + (rm[c.id] ? '' : ' · <em>' + esc(T('لا يوجد إيميل')) + '</em>') + '</small></span><button type="button" data-unsel="' + c.id + '" title="' + esc(T('إزالة من الطلب')) + '" aria-label="' + esc(T('إزالة من الطلب')) + ': ' + esc(c.name) + '">' + ic('x', 'w-4 h-4') + '</button></li>'; }).join('') + '</ul>' : '<p>' + esc(T('تظهر هنا الشركات التي تختارها، وما سيُطلب من كل منها.')) + '</p>'); }
  res.addEventListener('click', function (e) { var b = e.target.closest('[data-unsel]'); if (!b) return; var id = b.dataset.unsel; Object.keys(sel).forEach(function (u) { delete sel[u][id]; }); res.querySelectorAll('input[data-cid="' + id + '"]').forEach(function (x) { x.checked = false; x.closest('.rfq-row').classList.remove('on'); }); updGo(); dsave(); });
  function updGo() { var ids = chosen(), n = ids.length, rm = reachOf(), noMail = ids.filter(function (id) { return !rm[id]; }).length;
    var bare = J ? J.items.filter(function (it) { return !picked(it.uid); }).length : 0;
    go.textContent = T('التالي: مراجعة الرسائل') + (n ? ' (' + n + ')' : ''); go.disabled = !n;
    meta.innerHTML = n || bare ? '<b>' + esc(nCos(n)) + '</b>' + (noMail ? ' · <em>' + noMail + ' ' + esc(T('بلا إيميل')) + '</em>' : '') + (bare ? ' · <em>' + esc(nItems(bare)) + ' ' + esc(T('دون شركة')) + '</em>' : '') : '';
    selDraw(rm);
    if (J) J.items.forEach(function (it) { var li = res.querySelector('[data-item="' + it.uid + '"]'); if (!li) return; var k = picked(it.uid); li.classList.toggle('rfq-miss', !k); var c = li.querySelector('[data-cnt]'); if (c) c.textContent = k ? k + ' ' + T('مختارة') : T('لم تُختر شركة'); }); }
  /* ---------- الخطوة 2: البنود والشركات بخانات اختيار ---------- */
  function row(v, i, dist) { var st = ST[v.status] || ['rfq-st-o', v.status || ''], on = sel[i] && sel[i][v.id];
    return '<label class="rfq-row' + (dist ? ' rfq-sub' : '') + (on ? ' on' : '') + (v.mine ? ' rfq-mine' : '') + '"><input type="checkbox" data-it="' + i + '" data-cid="' + v.id + '"' + (on ? ' checked' : '') + '><i class="' + st[0] + '" title="' + esc(T(st[1])) + '"></i><b>' + esc(v.name) + '</b>'
      + (dist ? '<small class="rfq-k">' + esc(T('موزّع')) + '</small>' : '') + (v.brand ? '<small class="rfq-bd">' + esc(T('مذكور في الملف')) + '</small>' : '')
      + (v.out ? '<button type="button" class="rfq-fo" data-asvc="' + v.id + '" data-u="' + i + '" title="' + esc(T('أضف التخصص إلى الشركة')) + '">' + esc(T('خارج التخصص')) + ' +</button>' : '')
      + ppChip(i, v.id) + (v.reach ? '' : '<small class="rfq-ne">' + esc(T('لا يوجد إيميل')) + '</small>') + '<a data-open="' + v.id + '" title="' + esc(T('فتح')) + '">↗</a></label>'; }
  /* آخر سعر وحدة قدّمته الشركة للبند نفسه أو لبند مشابه، من عروض الأسعار المسجّلة */
  var PP = {}, ppT = null;
  function ppChip(u, id) { var it = byU(u), x = it && PP[it.item] && PP[it.item][id]; if (!x) return '';
    return '<small class="rfq-pp' + (x[3] ? ' sim' : '') + '" title="' + esc([x[3], x[4]].filter(Boolean).join(' · ')) + '">' + esc(T(x[3] ? 'سعر بند مشابه' : 'آخر سعر للوحدة')) + (x[3] ? ' (<bdi>' + esc(x[3].length > 32 ? x[3].slice(0, 31) + '…' : x[3]) + '</bdi>)' : '') + ' <bdi dir="ltr">' + esc((+x[0]).toLocaleString('en-US') + (x[1] ? ' ' + x[1] : '')) + '</bdi> · <bdi dir="ltr">' + esc(x[2]) + '</bdi></small>'; }
  function ppLoad() { clearTimeout(ppT); ppT = setTimeout(function () { if (!J) return; var n = {}; J.items.forEach(function (it) { if (it.item && !it.edit && !PP[it.item]) n[it.item] = 1; }); n = Object.keys(n); if (!n.length) return;
    post({ action: 'rfq_prev', names: JSON.stringify(n) }).then(function (j) { if (!j || !j.ok) return; n.forEach(function (x) { PP[x] = (j.p || {})[x] || {}; });
      res.querySelectorAll('.rfq-row input[data-cid]').forEach(function (b) { var r = b.parentNode, h = ppChip(b.dataset.it, +b.dataset.cid); if (h && !r.querySelector('.rfq-pp')) r.querySelector('b').insertAdjacentHTML('afterend', h); }); }).catch(function () {}); }, 60); }
  function list(it, i, all) { var vs = it.vendors, show = all ? vs : vs.filter(function (v, k) { return k < 6 || v.mine || (sel[i] && (sel[i][v.id] || (v.dists || []).some(function (x) { return sel[i][x.id]; }))); });
    return show.map(function (v) { return row(v, i) + (v.dists || []).map(function (x) { return row(x, i, true); }).join(''); }).join('') + (vs.length > show.length ? '<button type="button" class="rfq-more" data-more="' + i + '">' + esc(T('عرض كل الشركات')) + ' (+' + (vs.length - show.length) + ')</button>' : ''); }
  /* اختيار تخصص البند: شرائح + بحث، ومنه تُعرض الشركات التي تقدّمه */
  var svcAll = null, svcP = null;
  function loadSvcs() { return svcP || (svcP = post({ action: 'rfq_svcs' }).then(function (j) { svcAll = (j && j.items) || []; }).catch(function () { svcP = null; })); }
  function esv(it) { return it.esv || (it.esv = (it.services || []).slice()); }
  function spHtml(it) { return '<div class="rfq-sp-b">' + esv(it).map(function (x, k) { return '<span class="rfq-sp-c" dir="auto">' + esc(x) + '<button type="button" data-spx="' + k + '" aria-label="' + esc(T('حذف')) + '">×</button></span>'; }).join('')
    + '<input type="search" data-spq autocomplete="off" dir="auto" placeholder="' + esc(esv(it).length ? T('أضف تخصصًا آخر…') : T('اختر التخصص أو ابحث عنه…')) + '"></div><div class="rfq-sp-l" hidden></div>'; }
  function spList(box) { var it = byU(box.dataset.sp), l = box.querySelector('.rfq-sp-l'), q = box.querySelector('[data-spq]').value.trim().toLowerCase(); if (!it) return; l.hidden = false;
    if (!svcAll) { l.innerHTML = '<small>' + esc(T('نحمّل التخصصات…')) + '</small>'; loadSvcs().then(function () { if (box.isConnected && svcAll) spList(box); }); return; }
    var on = {}; esv(it).forEach(function (x) { on[x.toLowerCase()] = 1; }); var r = svcAll.filter(function (x) { return !on[x[0].toLowerCase()] && (!q || x[0].toLowerCase().indexOf(q) >= 0); });
    l.innerHTML = r.length ? r.map(function (x) { return '<button type="button" data-spa="' + esc(x[0]) + '"><span dir="auto">' + esc(x[0]) + '</span><em class="' + (x[1] ? '' : 'z') + '">' + esc(nCos(x[1])) + '</em></button>'; }).join('') : '<small>' + esc(T('لا يوجد تخصص بهذا الاسم في قاعدة المعرفة.')) + '</small>'; }
  function spDraw(box, open) { box.innerHTML = spHtml(byU(box.dataset.sp)); var i = box.querySelector('[data-spq]'); if (open) { i.focus(); spList(box); } }
  res.addEventListener('focusin', function (e) { if (e.target.dataset && e.target.dataset.spq != null) spList(e.target.closest('[data-sp]')); });
  res.addEventListener('input', function (e) { if (e.target.dataset && e.target.dataset.spq != null) spList(e.target.closest('[data-sp]')); });
  res.addEventListener('keydown', function (e) { if (!e.target.dataset || e.target.dataset.spq == null) return; var bx = e.target.closest('[data-sp]'), l = bx.querySelector('.rfq-sp-l');
    if (e.key === 'Enter') { e.preventDefault(); var f1 = l.querySelector('[data-spa]'); if (f1 && !l.hidden) f1.click(); } else if (e.key === 'Escape' && !l.hidden) { e.preventDefault(); e.stopPropagation(); l.hidden = true; } else if (e.key === 'Backspace' && !e.target.value) { var it = byU(bx.dataset.sp); if (esv(it).length) { esv(it).pop(); spDraw(bx, true); } } });
  res.addEventListener('click', function (e) { var a = e.target.closest('[data-spa],[data-spx]'), bx = e.target.closest('[data-sp]'); res.querySelectorAll('[data-sp]').forEach(function (b) { if (b !== bx) b.querySelector('.rfq-sp-l').hidden = true; });
    if (!bx) return; if (a) { var it = byU(bx.dataset.sp), l = esv(it); if (a.dataset.spa != null) { if (l.length < 6) l.push(a.dataset.spa); } else l.splice(+a.dataset.spx, 1); return spDraw(bx, a.dataset.spa != null); } bx.querySelector('[data-spq]').focus(); });
  /* تغيّر التخصص: نجلب شركاته، ونُبقي ما اختاره المستخدم أو أضافه بنفسه */
  function bySvc(it) { var g0 = gen, u = it.uid, want = it.services.join('|'); it.busy = true; redrawItem(u);
    (it.services.length ? post({ action: 'rfq_bysvc', services: it.services }) : Promise.resolve({ ok: true, items: [] })).then(function (j) { if (g0 !== gen || !J || byU(u) !== it || it.services.join('|') !== want) return; if (!j || !j.ok) throw new Error((j && j.error) || T('حدثت مشكلة.'));
      var s = sel[u] = sel[u] || {}, old = {}, got = {}; it.vendors.forEach(function (v) { old[v.id] = v; }); var l = j.items.map(function (v) { got[v.id] = 1; var o = old[v.id]; if (o) { v.brand = o.brand; if (o.mine) v.mine = true; } return v; });
      it.vendors.forEach(function (v) { if (got[v.id]) return; var keep = v.mine || v.brand || s[v.id] || (v.dists || []).some(function (x) { return s[x.id]; }); if (keep) { if (it.services.length && !v.brand) v.out = 1; else delete v.out; l.push(v); } });
      it.vendors = l; if (!picked(u)) l.filter(function (v) { return v.status === 'active' && v.reach; }).slice(0, 3).forEach(function (v) { s[v.id] = true; }); delete it.busy; if (!it.edit) redrawItem(u); dsave(); })
      .catch(function (e) { if (g0 !== gen) return; delete it.busy; if (!it.edit) redrawItem(u); fail(e.message); }); }
  function itemHtml(it, k) { var u = it.uid;
    if (it.edit) return '<li data-item="' + u + '" class="rfq-ed"><span class="rfq-n">' + (k + 1) + '</span><div class="min-w-0 flex-1"><div class="rfq-edf">'
      + '<label class="rfq-lb">' + esc(T('البند')) + '<input class="rfq-in" data-ef="item" dir="auto" value="' + esc(it.item) + '" placeholder="' + esc(T('مثال: Cisco Catalyst 9300 48-port')) + '"></label>'
      + '<label class="rfq-lb rfq-edq">' + esc(T('الكمية')) + '<input class="rfq-in" data-ef="qty" dir="auto" value="' + esc(it.qty) + '"></label>'
      + '<label class="rfq-lb rfq-eds">' + esc(T('المواصفات')) + '<input class="rfq-in" data-ef="spec" dir="auto" value="' + esc(it.spec) + '"></label>'
      + '<div class="rfq-lb rfq-eds">' + esc(T('التخصص')) + '<div class="rfq-sp" data-sp="' + u + '">' + spHtml(it) + '</div><small>' + esc(T('بعد الحفظ نعرض الشركات التي تقدّم هذا التخصص لتختار منها.')) + '</small></div></div>'
      + '<div class="rfq-edb"><button type="button" class="btn-primary" data-esave="' + u + '">' + esc(T('حفظ')) + '</button><button type="button" class="btn-ghost" data-ecancel="' + u + '">' + esc(T('إلغاء')) + '</button></div></div></li>';
    return '<li data-item="' + u + '"' + (it.mine ? ' class="rfq-mine-li"' : '') + '><span class="rfq-n">' + (k + 1) + '</span><div class="min-w-0 flex-1"><div class="rfq-it"><b dir="auto">' + esc(it.item) + '</b>' + (it.qty ? '<span class="rfq-q">× ' + esc(it.qty) + '</span>' : '')
      + '<span class="rfq-iact"><button type="button" data-edit="' + u + '" title="' + esc(T('تعديل')) + '">✎</button><button type="button" data-idel="' + u + '" title="' + esc(T('حذف')) + '">' + ic('trash', 'w-4 h-4') + '</button></span></div>'
      + (it.spec ? '<p dir="auto">' + esc(it.spec) + '</p>' : '')
      + (it.services.length ? '<div class="rfq-svc">' + it.services.map(function (x) { return '<span>' + esc(x) + '</span>'; }).join('') + '</div>' : '')
      + '<div class="rfq-clh"><span data-cnt></span>' + (it.vendors.length ? '<button type="button" data-all="' + u + '">' + esc(T('اختر الكل')) + '</button><button type="button" data-none="' + u + '">' + esc(T('إلغاء الاختيار')) + '</button>' : '') + '</div>'
      + '<div class="rfq-cl" data-list="' + u + '">' + (it.busy ? '<span class="rfq-none"><i class="rfq-spin"></i> ' + esc(T('نبحث عن الشركات التي تقدّم هذا التخصص…')) + '</span>' : it.vendors.length ? list(it, u) : '<span class="rfq-none">' + (it.services.length ? esc(T('لا توجد شركة مسجّلة بهذا التخصص بعد. أضف أي شركة بالبحث.')) : esc(T('اختر تخصص البند لنعرض الشركات التي تقدّمه، أو أضف شركة بالبحث.')) + ' <button type="button" class="rfq-lnk" data-edit="' + u + '">' + esc(T('اختر التخصص')) + '</button>') + '</span>') + '</div>'
      + '<div class="rfq-find"><button type="button" class="rfq-add" data-find="' + u + '">+ ' + esc(T('أضف شركة')) + '</button></div></div></li>'; }
  function drawItems() {
    step = 'items'; var j = J; stamp(); setTimeout(function () { dsave(); }, 0); var n = j.items.length, h = '';
    h += '<div class="rfq-2"><aside class="rfq-side"><h3>' + esc(T('تفاصيل الطلب')) + '</h3><div class="rfq-sum rfq-sum-ed"><div class="rfq-hf"><label class="rfq-lb rfq-hf-t">' + esc(T('عنوان الطلب')) + '<input class="rfq-in" data-hf="title" dir="auto" value="' + esc(j.title || '') + '" placeholder="' + esc(T('مثال: توريد أجهزة شبكات')) + '"></label>'
      + '<label class="rfq-lb">' + esc(T('العميل')) + '<input class="rfq-in" data-hf="client" dir="auto" value="' + esc(j.client || '') + '"></label>'
      + '<label class="rfq-lb">' + esc(T('آخر موعد للعروض')) + '<input class="rfq-in" type="date" data-hf="deadline" value="' + esc(iso(j.deadline)) + '"></label></div>'
      + '<div class="rfq-kpi"><span><b data-k="n">' + n + '</b>' + esc(T('البنود')) + '</span>' + (j.file ? '<span><b>' + (j.nv || 0) + '</b>' + esc(T('مورد مرشّح')) + '</span>' : '') + '</div></div>'
      + (j.dl0 && !j.deadline ? '<p class="rfq-hint">' + esc(T('الموعد في الملف')) + ': <span dir="auto">' + esc(j.dl0) + '</span></p>' : '')
      + '<div class="rfq-sel" id="rfq-sel"></div></aside><div class="rfq-main"><p class="rfq-hint">' + esc(T('اختر لكل بند الشركات التي سيصلها الطلب. كل شركة تصلها رسالة مستقلة بالبنود المطلوبة منها فقط.')) + '</p>';
    h += '<ol class="rfq-items">' + j.items.map(itemHtml).join('') + '</ol><button type="button" class="rfq-additem" data-iadd>+ ' + esc(T('أضف بندًا')) + '</button></div></div>';
    res.innerHTML = h; nx.hidden = true; go.hidden = false; back.hidden = false; back.textContent = j.file ? T('ملف آخر') : T('ابدأ من جديد'); setStep(1); updGo(); mine(); ppLoad();
    var e1 = res.querySelector('.rfq-ed input'); if (e1) e1.focus();
  }
  function redrawItem(u) { var it = byU(u), li = res.querySelector('[data-item="' + u + '"]'); if (!it || !li) return drawItems(); li.outerHTML = itemHtml(it, J.items.indexOf(it)); updGo(); ppLoad(); }
  /* هل تخصص الشركة ضمن خدمات البند؟ */
  function fits(it, v) { var h = {}; (v.svc || []).forEach(function (x) { h[String(x).toLowerCase()] = 1; }); return (it.services || []).some(function (x) { return h[String(x).toLowerCase()]; }); }
  function askSvc(it, v) { /* سؤال بعد اختيار شركة من خارج التخصص: نضيف التخصص إليها أم نكمل دونه */
    return new Promise(function (ok) { var g = document.createElement('dialog'), done = null; g.className = 'rfq-sq w-[min(480px,92vw)] p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl';
      g.innerHTML = '<form method="dialog" class="p-6"><h3 class="text-base font-bold text-ink-900 mb-1">' + esc(T('هل تضيف التخصص إلى الشركة؟')) + '</h3><p class="text-sm text-ink-600 leading-7"><bdi><b>' + esc(v.name) + '</b></bdi> ' + esc(T('اختيرت للبند، لكنها غير مسجّلة بتخصصه. لو أضفت التخصص إليها، سنرشّحها تلقائيًا في الطلبات القادمة.')) + '</p>'
        + '<div class="rfq-sq-l">' + it.services.map(function (x, k) { return '<label><input type="checkbox" value="' + esc(x) + '"' + (k === 0 ? ' checked' : '') + '><span dir="auto">' + esc(x) + '</span></label>'; }).join('') + '</div>'
        + '<div class="flex flex-wrap justify-end gap-2 mt-6"><button type="button" class="btn-ghost" data-x>' + esc(T('لا، أكمل دون إضافة')) + '</button><button type="submit" class="btn-primary" data-ok>' + esc(T('نعم، أضف التخصص')) + '</button></div></form>';
      document.body.appendChild(g); var b = g.querySelector('[data-ok]'), pk = function () { return [].slice.call(g.querySelectorAll('input:checked')).map(function (x) { return x.value; }); };
      g.addEventListener('change', function () { b.disabled = !pk().length; }); g.querySelector('[data-x]').onclick = function () { g.close(); }; g.querySelector('form').onsubmit = function (e) { e.preventDefault(); done = pk(); g.close(); };
      g.addEventListener('close', function () { g.remove(); ok(done); }); g.showModal(); setTimeout(function () { b.focus(); }, 30); }); }
  function offerSvc(u, id) { var it = byU(u), v = it && it.vendors.filter(function (x) { return x.id === id; })[0], g0 = gen; if (!v || !it.services.length) return;
    askSvc(it, v).then(function (l) { if (!l || !l.length) return; return post({ action: 'rfq_addsvc', id: id, services: l }).then(function (j) { if (g0 !== gen) return; if (!j || !j.ok) throw new Error((j && j.error) || T('حدثت مشكلة.'));
      J.items.forEach(function (z) { z.vendors.forEach(function (w) { if (w.id !== id) return; svcAll = svcP = null; w.svc = j.svc; if (w.out && fits(z, w)) delete w.out; }); if (res.querySelector('[data-item="' + z.uid + '"]') && !z.edit && z.vendors.some(function (w) { return w.id === id; })) redrawItem(z.uid); }); dsave(); }); }).catch(function (e) { if (g0 === gen) fail(e.message); }); }
  function finder(u, box) { setTimeout(function () { find(u, box.querySelector('input')); }, 0); box.innerHTML = '<div class="rfq-fs"><input class="rfq-in" type="search" data-fq="' + u + '" placeholder="' + esc(T('اختر أي شركة، أو ابحث بالاسم أو الدومين أو التخصص')) + '" autocomplete="off"><div class="rfq-fr"></div></div>'; box.querySelector('input').focus(); }
  var fSeq = 0; function find(u, inp) { if (!inp) return; var out = inp.nextElementSibling, sq = ++fSeq; post({ action: 'rfq_find', q: inp.value.trim() }).then(function (j) { if (sq !== fSeq || !inp.isConnected) return; var it = byU(u), have = {}; if (!it) return; it.vendors.forEach(function (x) { have[x.id] = 1; });
      var l = j.items || []; l.forEach(function (x) { x.fit = !it.services.length || fits(it, x); }); l.sort(function (x, y) { return (have[x.id] ? 1 : 0) - (have[y.id] ? 1 : 0); }); out._items = l;
      out.innerHTML = l.length ? l.map(function (x, k) { return '<button type="button" data-fpick="' + k + '"' + (have[x.id] ? ' disabled' : '') + '><span class="rfq-fav">' + esc(String(x.name).charAt(0).toUpperCase()) + '</span><span><b>' + esc(x.name) + '</b><small><bdi>' + esc((x.svc || []).slice(0, 3).join(' · ') || x.domain || '') + '</bdi></small></span>' + (have[x.id] ? '<em>' + esc(T('مضافة')) + '</em>' : (x.fit ? '' : '<em class="rfq-fo">' + esc(T('خارج التخصص')) + '</em>') + (x.reach ? '' : '<em class="rfq-ne">' + esc(T('لا يوجد إيميل')) + '</em>')) + '</button>'; }).join('') : '<small class="rfq-fe">' + esc(T('لا توجد شركة بهذا الاسم. أضفها من «شركة جديدة» أولًا.')) + '</small>'; }).catch(function () {}); }
  var ft; res.addEventListener('input', function (e) {
    var hf = e.target.dataset.hf; if (hf && J) { J[hf] = e.target.value; e.target.classList.remove('rfq-bad'); return; }
    var u = e.target.dataset.fq; if (!u) return; clearTimeout(ft); var inp = e.target; ft = setTimeout(function () { find(u, inp); }, 250);
  });
  res.addEventListener('change', function (e) {
    var c = e.target.closest('input[type=checkbox][data-it]'); if (c) { var k = c.dataset.it; sel[k] = sel[k] || {}; sel[k][c.dataset.cid] = c.checked; res.querySelectorAll('input[data-it="' + k + '"][data-cid="' + c.dataset.cid + '"]').forEach(function (x) { x.checked = c.checked; x.closest('.rfq-row').classList.toggle('on', c.checked); }); updGo(); return; }
    var sn = e.target.closest('input[name=rfq-snd]'); if (sn) return updSend();
  });
  res.addEventListener('click', function (e) {
    var o = e.target.closest('[data-open]'); if (o) { e.preventDefault(); e.stopPropagation(); if (window.vdOpen) window.vdOpen(+o.dataset.open); return; }
    var m = e.target.closest('[data-more]'); if (m) { var i = m.dataset.more; m.parentNode.innerHTML = list(byU(i), i, true); return; }
    var al = e.target.closest('[data-all],[data-none]'); if (al) { var ix = al.dataset.all != null ? al.dataset.all : al.dataset.none, on = al.dataset.all != null, iv = byU(ix); sel[ix] = {};
      if (on) iv.vendors.forEach(function (v) { sel[ix][v.id] = true; (v.dists || []).forEach(function (x) { sel[ix][x.id] = true; }); });
      res.querySelector('[data-list="' + ix + '"]').innerHTML = list(iv, ix, on); updGo(); return; }
    var ed = e.target.closest('[data-edit]'); if (ed) { byU(ed.dataset.edit).edit = true; return redrawItem(ed.dataset.edit); }
    var es = e.target.closest('[data-esave]'); if (es) { var u1 = es.dataset.esave, it1 = byU(u1), li1 = es.closest('li'), nm = li1.querySelector('[data-ef=item]').value.trim(); if (!nm) { li1.querySelector('[data-ef=item]').focus(); return; }
      it1.item = nm; it1.qty = li1.querySelector('[data-ef=qty]').value.trim(); it1.spec = li1.querySelector('[data-ef=spec]').value.trim(); it1.edit = false; it1.mine = true; delete it1.fresh; var ns = esv(it1), ch1 = ns.join('|') !== (it1.services || []).join('|'); it1.services = ns; delete it1.esv; return ch1 ? bySvc(it1) : redrawItem(u1); }
    var ec = e.target.closest('[data-ecancel]'); if (ec) { var it2 = byU(ec.dataset.ecancel); if (it2.fresh) { J.items.splice(J.items.indexOf(it2), 1); delete sel[it2.uid]; return drawItems(); } it2.edit = false; delete it2.esv; return redrawItem(it2.uid); }
    var dl2 = e.target.closest('[data-idel]'); if (dl2) { var it3 = byU(dl2.dataset.idel); var gi = function () { J.items.splice(J.items.indexOf(it3), 1); delete sel[it3.uid]; drawItems(); }; if (picked(it3.uid) || it3.vendors.length) { vdAsk(T('حذف هذا البند من الطلب؟'), { danger: true }).then(function (ok) { if (ok) gi(); }); return; } return gi(); }
    if (e.target.closest('[data-iadd]')) { J.items.push({ item: '', qty: '', spec: '', services: [], vendors: JSON.parse(JSON.stringify(J.pre || [])), edit: true, fresh: true }); preSel(); return drawItems(); }
    var fd2 = e.target.closest('[data-find]'); if (fd2) return finder(fd2.dataset.find, fd2.parentNode);
    var fp = e.target.closest('[data-fpick]'); if (fp) { var fr = fp.closest('.rfq-fr'), x = fr._items[+fp.dataset.fpick], u3 = fr.previousElementSibling.dataset.fq, it4 = byU(u3);
      if (!it4.vendors.some(function (v) { return v.id === x.id; })) { x.mine = true; if (!x.fit) x.out = 1; delete x.fit; it4.vendors.push(x); } sel[u3] = sel[u3] || {}; sel[u3][x.id] = true; J.nv = (J.nv || 0) + 1; redrawItem(u3); if (x.out) offerSvc(u3, x.id); return; }
    var as = e.target.closest('[data-asvc]'); if (as) { e.preventDefault(); e.stopPropagation(); return offerSvc(as.dataset.u, +as.dataset.asvc); }
    var rb = e.target.closest('[data-re],[data-rd],[data-rs],[data-rc],[data-radd]'); if (rb) return rowAct(rb);
    var pv = e.target.closest('[data-pv]'); if (pv) { var cd = pv.closest('[data-card]'), v = pv.dataset.pv === 'view'; cd.querySelectorAll('[data-pv]').forEach(function (x) { x.classList.toggle('on', x === pv); });
      cd.querySelector('.rfq-epane').hidden = v; var box = cd.querySelector('.rfq-pv'); box.hidden = !v; if (v) box.innerHTML = pvHtml(+cd.dataset.card); return; }
    var a = e.target.closest('[data-act]'); if (a) act(a, e);
  });
  function preselect() { stamp(); if (J.dl0 == null) { J.dl0 = J.deadline || ''; J.deadline = iso(J.deadline); J.o = { title: J.title || '', client: J.client || '', deadline: J.deadline }; } J.items.forEach(function (it) { var u = it.uid; sel[u] = {}; var br = it.vendors.filter(function (v) { return v.brand; });
    var pk = br.length ? br : it.vendors.filter(function (v) { return v.status === 'active' && v.reach; }).slice(0, 3); pk.forEach(function (v) { sel[u][v.id] = true; }); }); }
  var man = $('rfq-manual'); if (man) man.addEventListener('click', function () { up.hidden = true; res.hidden = false; d.classList.add('rfq-wide');
    J = { o: { title: '', client: '', deadline: '' }, title: '', client: '', deadline: '', file: '', tok: '', nv: 0, items: [{ item: '', qty: '', spec: '', services: [], vendors: [], edit: true, fresh: true }] }; sel = {}; drawItems();
    J0 = J; });
  // بنود طلب بدأ من شركات محددة: كل بند جديد يبدأ بها مختارة
  function preSel() { if (!J.pre) return; stamp(); J.items.forEach(function (it) { if (sel[it.uid] || !it.fresh) return; sel[it.uid] = {}; J.pre.forEach(function (v) { sel[it.uid][v.id] = true; }); }); }
  window.vdRfqWith = function (ids, pf) { if (busy) return; if (ids.length > 100 && window.fxToast) fxToast(T('يصل طلب التسعير إلى 100 شركة في المرة الواحدة، فاخترنا أول 100.'), 'info');
    post({ action: 'rfq_find', ids: ids.slice(0, 100).join(',') }).then(function (j) { if (!j || !j.ok) throw new Error((j && j.error) || T('حدثت مشكلة.')); reset(); if (!d.open) d.showModal(); up.hidden = true; res.hidden = false; d.classList.add('rfq-wide');
      J = { o: { title: '', client: '', deadline: '' }, title: '', client: '', deadline: '', file: '', tok: '', nv: 0, pre: j.items.map(function (v) { v.mine = 1; return v; }), items: [{ item: '', qty: '', spec: '', services: [], vendors: JSON.parse(JSON.stringify(j.items)), edit: true, fresh: true }] }; sel = {};
      /* بنود جاهزة من «أنجزها لي»: كل بند مع من يقدم خدمته من الشركات المختارة */
      if (pf && pf.items && pf.items.length) { J.title = pf.title || ''; J.client = pf.client || ''; J.deadline = pf.deadline || ''; J.nv = j.items.length; J.items = pf.items.map(function (x) { var s = (x.services || []).map(function (q) { return q.toLowerCase(); }), v = j.items.filter(function (c) { return (c.svc || []).some(function (q) { return s.indexOf(String(q).toLowerCase()) >= 0; }); }); return { item: x.item, qty: x.qty || '', spec: x.spec || '', services: x.services || [], vendors: JSON.parse(JSON.stringify(v.length ? v : j.items)) }; }); stamp(); J.items.forEach(function (it) { sel[it.uid] = {}; it.vendors.forEach(function (c) { sel[it.uid][c.id] = true; }); }); drawItems(); J0 = J; return; }
      preSel(); drawItems(); J0 = J; }).catch(function (e) { if (window.fxToast) fxToast(e.message, 'error'); }); };
  /* «أنجزها لي»: يرفع كراسة الشروط بالتحليل نفسه، ثم يختار لكل بند من اتفق عليه الفريق */
  var hook = null;
  window.vdRfqFile = function (file, cb) { if (busy) return cb(new Error(T('حدثت مشكلة.'))); reset(); if (!d.open) d.showModal(); up.hidden = false; res.hidden = true; var t = new DataTransfer(); t.items.add(file); f.files = t.files; f.dispatchEvent(new Event('change', { bubbles: true })); if (!f.files[0]) return cb(new Error(T('تعذّر رفع الملف.'))); hook = cb; nx.disabled = false; nx.click(); };
  window.vdRfqPick = function (ids, pf) { if (!J || !J.items.length) return false; if (pf) { J.client = J.client || pf.client || ''; J.deadline = pf.deadline || J.deadline; } J.items.forEach(function (it) { var v = (it.vendors || []).filter(function (c) { return ids.indexOf(c.id) >= 0; }); if (!v.length) return; sel[it.uid] = {}; v.forEach(function (c) { sel[it.uid][c.id] = true; }); }); drawItems(); return true; };
  nx.addEventListener('click', function () {
    if (!f.files[0]) return; nx.disabled = true; up.hidden = true; res.hidden = false; d.classList.add('rfq-wide'); setStep(1); var g0 = gen;
    var file = f.files[0];
    /* PDF والصور: نستخرج النص في المتصفح أولًا (PDF.js + OCR) بالأداة نفسها في قاعدة المعرفة، دون ذكاء اصطناعي */
    var local = (window.extractText && /\.(pdf|png|jpe?g|webp|bmp)$/i.test(file.name))
      ? (loading(T('نقرأ الملف…'), ''), Promise.race([window.extractText(file, function (p, kind) { var b = res.querySelector('.rfq-load b'); if (b) b.textContent = (kind === 'ocr' ? T('نقرأ النص من الصور…') : T('نقرأ الملف…')) + ' ' + Math.round(p * 100) + '%'; }),
          new Promise(function (r) { setTimeout(function () { r(null); }, 180000); })]).catch(function () { return null; }))
      : Promise.resolve(null);
    local.then(function (x) { if (g0 !== gen) throw { stale: 1 }; loading(T('نحلّل الملف ونطابق بنوده مع مورديك…'), T('قد يستغرق ذلك دقيقة أو أكثر للملفات الكبيرة، أبقِ النافذة مفتوحة.'));
      var o = { action: 'rfq_analyze' }; if (x && x.text) { o.client_text = x.text; o.client_method = x.method || 'browser'; }
      return post(o, file); }).then(function (j) { /* التحليل يعمل في الخلفية: نسأل عن النتيجة كل ثانيتين ونصف */
        if (g0 !== gen) throw { stale: 1 }; if (j && j.draft) did = j.draft; if (j && j.ok && j.job) { pT0 = 0; prog(null, file.name); }
        if (j && j.ok && j.job) return new Promise(function (ok, no) { var tries = 0; (function poll() { setTimeout(function () { if (g0 !== gen) return no({ stale: 1 }); post({ action: 'rfq_job', job: j.job }).then(function (r) { if (g0 !== gen) return no({ stale: 1 }); if (r && r.ok && r.wait && ++tries < 150) { prog(r.p, file.name, r.el); return poll(); } ok(r && r.wait ? { ok: false } : r); }).catch(function () { if (++tries < 150) poll(); else no(new Error(T('تعذّر تحليل الملف.'))); }); }, 2500); })(); });
        return j; }).then(function (j) { if (g0 !== gen) throw { stale: 1 }; if (j && j.draft) did = j.draft; if (!j || !j.ok) throw new Error((j && j.error) || T('تعذّر تحليل الملف.')); J = j; preselect(); drawItems(); if (hook) { var h = hook; hook = null; h(null, j); } })
      .catch(function (e) { if (hook) { var h = hook; hook = null; h(e && e.message ? e : new Error(T('تعذّر تحليل الملف.'))); } if (e && e.stale || g0 !== gen) return; res.innerHTML = '<div class="rfq-err">' + esc(e.message || T('تعذّر تحليل الملف.')) + reBtn(did) + '</div>'; back.hidden = false; nx.hidden = true; });
  });
  /* ---------- الخطوة 3: معاينة رسالة لكل شركة ---------- */
  /* بنود كل شركة: البنود المختارة لها + تعديلاتها الخاصة + بنود أُضيفت لرسالتها وحدها */
  function itemsOf(id) { var c = C[id] || {}, ov = c.ov || {}, out = [];
    J.items.forEach(function (it) { if (!it.fresh && sel[it.uid] && sel[it.uid][id]) { var o = ov[it.uid] || it; out.push({ k: it.uid, item: o.item, qty: o.qty, spec: o.spec }); } });
    (c.extra || []).forEach(function (x) { if (x.item || x.edit) out.push({ k: x.k, item: x.item, qty: x.qty, spec: x.spec }); }); return out; }
  function rowsHtml(id) { var c = C[id], it = itemsOf(id);
    return '<div class="rfq-tbl rfq-tbl-ed" dir="ltr"><table><tr><th>#</th><th>Item</th><th>Qty</th><th></th></tr>' + it.map(function (x, k) {
      if (c.edk === x.k) return '<tr class="rfq-tr-ed"><td>' + (k + 1) + '</td><td><input class="rfq-in" dir="auto" data-rf="item" value="' + esc(x.item) + '" placeholder="Item"><input class="rfq-in" dir="auto" data-rf="spec" value="' + esc(x.spec) + '" placeholder="' + esc(T('المواصفات')) + '"></td><td><input class="rfq-in" dir="auto" data-rf="qty" value="' + esc(x.qty) + '"></td><td class="rfq-ra"><button type="button" class="rfq-ok" data-rs="' + x.k + '" title="' + esc(T('حفظ')) + '">✓</button><button type="button" data-rc="' + x.k + '" title="' + esc(T('إلغاء')) + '">✕</button></td></tr>';
      return '<tr' + ((c.ov && c.ov[x.k]) || x.k.charAt(0) === 'x' ? ' class="rfq-mine"' : '') + '><td>' + (k + 1) + '</td><td dir="auto">' + esc(x.item) + (x.spec ? '<small>' + esc(x.spec) + '</small>' : '') + '</td><td dir="auto">' + esc(x.qty) + '</td><td class="rfq-ra"><button type="button" data-re="' + x.k + '" title="' + esc(T('تعديل')) + '">✎</button><button type="button" data-rd="' + x.k + '" title="' + esc(T('حذف')) + '">' + ic('trash', 'w-4 h-4') + '</button></td></tr>'; }).join('')
      + '</table><button type="button" class="rfq-addrow" data-radd="' + id + '">+ ' + esc(T('أضف بندًا لهذه الرسالة')) + '</button></div>'; }
  function sign() { return 'Best regards,\n' + (V.me || '') + (V.ws ? '\n' + V.ws : ''); } // الرسائل للموردين بالإنجليزية دائمًا
  function intro() { return 'Greetings,\n\nKindly provide us with your best quotation for the items listed in the table below and in the attached files, including unit price, delivery lead time, warranty and quotation validity.' + (J.deadline ? '\nWe would appreciate receiving your offer by: ' + J.deadline + '.' : ''); }
  function greet(n) { return 'Dear ' + n + ' Team,'; }
  function attChip(a, on, scope, cid) { var mn = scope === 'own' || (a.mine && scope !== 'g-toggle') || (scope === 'g-toggle' && (!on || a.mine)); return '<span class="rfq-at' + (on ? '' : ' off') + (mn ? ' rfq-mine' : '') + '">' + (scope === 'g-toggle' ? '<input type="checkbox" data-act="tog" data-cid="' + cid + '" data-tok="' + a.tok + '"' + (on ? ' checked' : '') + '>' : '📎') + '<bdi dir="ltr">' + esc(a.name) + '</bdi><small>' + kb(a.size) + '</small>'
      + (scope === 'g' ? '<button type="button" data-act="rmg" data-tok="' + a.tok + '" aria-label="×">×</button>' : scope === 'own' ? '<button type="button" data-act="rmo" data-cid="' + cid + '" data-tok="' + a.tok + '" aria-label="×">×</button>' : '') + '</span>'; }
  function drawG() { $('rfq-gatt').innerHTML = G.atts.map(function (a) { return attChip(a, true, 'g'); }).join('') + '<button type="button" class="rfq-add" data-act="addg">+ ' + esc(T('أضف مرفقًا للجميع')) + '</button>'; }
  function cardAtt(id) { var c = C[id]; return G.atts.map(function (a) { return attChip(a, !c.off[a.tok], 'g-toggle', id); }).join('') + c.own.map(function (a) { return attChip(a, true, 'own', id); }).join('') + '<button type="button" class="rfq-add" data-act="addo" data-cid="' + id + '">+ ' + esc(T('مرفق لهذه الشركة فقط')) + '</button>'; }
  function card(id, open) { var c = C[id], it = itemsOf(id);
    var na = G.atts.filter(function (a) { return !c.off[a.tok]; }).length + c.own.length;
    return '<details class="rfq-mail' + (c.to.length ? '' : ' rfq-mail-x') + '" data-card="' + id + '"' + (open ? ' open' : '') + '><summary><span class="rfq-mail-h"><i class="rfq-dot"></i><b>' + esc(c.name) + '</b><small>' + esc(nItems(it.length)) + (na ? ' · 📎 ' + na : '') + '</small>' + (c.to.length ? '<bdi dir="ltr" class="rfq-mail-to">' + esc(c.to.join(', ')) + '</bdi>' : '<span class="rfq-tag rfq-tag-x">' + esc(T('لا يوجد إيميل')) + '</span>') + '</span></summary>'
      + '<div class="rfq-mail-b"><div class="rfq-pvt"><button type="button" data-pv="edit" class="on">✎ ' + esc(T('تعديل')) + '</button><button type="button" data-pv="view">👁 ' + esc(T('معاينة كما تصل')) + '</button></div><div class="rfq-epane"><div><label class="rfq-lb">' + esc(T('المستلم')) + '<input class="rfq-in" dir="ltr" data-f="to" data-cid="' + id + '" value="' + esc(c.to.concat(c.bad || []).join(', ')) + '" placeholder="name@company.com"' + ((c.bad || []).length ? ' aria-invalid="true"' : '') + '>' + ((c.bad || []).length ? '<span class="vd-ferr">' + esc(T('عنوان غير صحيح: %s').replace('%s', c.bad.join(', '))) + '</span>' : '') + '</label>'
      + '<label class="rfq-lb">' + esc(T('عنوان الرسالة')) + '<input class="rfq-in" dir="auto" data-f="subject" dir="auto" data-cid="' + id + '" value="' + esc(c.subject) + '"></label>'
      + '<label class="rfq-lb">' + esc(T('نص الرسالة')) + '<textarea class="rfq-in" rows="6" dir="auto" data-f="body" dir="auto" data-cid="' + id + '">' + esc(c.body) + '</textarea></label>'
      + '</div><div><div class="rfq-lb">' + esc(T('البنود في هذه الرسالة')) + '<div data-rows="' + id + '">' + rowsHtml(id) + '</div></div>'
      + '<label class="rfq-lb">' + esc(T('النص الختامي')) + (c.fEd ? ' <button type="button" class="rfq-lnk" data-act="useg" data-cid="' + id + '">' + esc(T('استخدم النص العام')) + '</button>' : '') + '<textarea class="rfq-in" rows="3" dir="auto" data-f="footer" dir="auto" data-cid="' + id + '">' + esc(c.footer) + '</textarea></label>'
      + '<div class="rfq-lb">' + esc(T('المرفقات')) + '<div class="rfq-atts" data-atts="' + id + '">' + cardAtt(id) + '</div></div></div></div><div class="rfq-pv" hidden></div></div></details>'; }
  /* معاينة الرسالة كما تصل للشركة */
  function pvHtml(id) { var c = C[id], it = itemsOf(id).filter(function (x) { return x.item; }), sn = res.querySelector('input[name=rfq-snd]:checked'), from = sn ? senders[sn.value] : '';
    var at = G.atts.filter(function (a) { return !c.off[a.tok]; }).concat(c.own);
    var br = function (t) { return esc(t).replace(/\n/g, '<br>'); };
    return '<div class="rfq-pvm" dir="ltr"><div class="rfq-pvh"><div><span>From</span><b>' + esc(from || '-') + '</b></div><div><span>To</span><b>' + esc(c.to.join(', ') || '-') + '</b></div><div><span>Subject</span><b dir="auto">' + esc(c.subject) + '</b></div></div>'
      + '<div class="rfq-pvb" dir="auto">' + lgHtml('rfq-pvl') + br(c.body) + (it.length ? '<table><tr><th>#</th><th>Item</th><th>Qty</th></tr>' + it.map(function (x, k) { return '<tr><td>' + (k + 1) + '</td><td dir="auto">' + esc(x.item) + (x.spec ? '<small>' + esc(x.spec) + '</small>' : '') + '</td><td>' + esc(x.qty) + '</td></tr>'; }).join('') + '</table>' : '') + (c.footer ? '<p>' + br(c.footer) + '</p>' : '') + '</div>'
      + (at.length ? '<div class="rfq-pva">' + at.map(function (a) { return '<span>📎 <bdi>' + esc(a.name) + '</bdi></span>'; }).join('') + '</div>' : '') + '</div>'; }
  function rowsRedraw(id) { var box = res.querySelector('[data-rows="' + id + '"]'); if (box) box.innerHTML = rowsHtml(id); var cd = res.querySelector('[data-card="' + id + '"] .rfq-mail-h small'); if (cd) { var c = C[id], na = G.atts.filter(function (a) { return !c.off[a.tok]; }).length + c.own.length; cd.textContent = nItems(itemsOf(id).filter(function (x) { return x.item; }).length) + (na ? ' · 📎 ' + na : ''); } var f1 = box && box.querySelector('.rfq-tr-ed input'); if (f1) f1.focus(); }
  function rowAct(b) { var cd = b.closest('[data-card]'), id = +cd.dataset.card, c = C[id]; c.ov = c.ov || {}; c.extra = c.extra || [];
    var ex = function (k) { return c.extra.filter(function (x) { return x.k === k; })[0]; };
    if (b.dataset.radd) { if (c.edk) return rowsRedraw(id); var nx2 = { k: 'x' + (++uidN), item: '', qty: '', spec: '', edit: true }; c.extra.push(nx2); c.edk = nx2.k; return rowsRedraw(id); }
    if (b.dataset.re) { c.edk = b.dataset.re; return rowsRedraw(id); }
    if (b.dataset.rc) { var e0 = ex(b.dataset.rc); if (e0 && !e0.item) c.extra.splice(c.extra.indexOf(e0), 1); c.edk = null; return rowsRedraw(id); }
    if (b.dataset.rs) { var tr = b.closest('tr'), v = {}; ['item', 'qty', 'spec'].forEach(function (f) { v[f] = tr.querySelector('[data-rf=' + f + ']').value.trim(); }); if (!v.item) { tr.querySelector('[data-rf=item]').focus(); return; }
      var e1 = ex(b.dataset.rs); if (e1) { e1.item = v.item; e1.qty = v.qty; e1.spec = v.spec; delete e1.edit; } else c.ov[b.dataset.rs] = v; c.edk = null; return rowsRedraw(id); }
    if (b.dataset.rd) { var k = b.dataset.rd, left = itemsOf(id).filter(function (x) { return x.k !== k && x.item; }).length;
      var gr = function () { var e2 = ex(k); if (e2) c.extra.splice(c.extra.indexOf(e2), 1); else if (sel[k]) { sel[k][id] = false; c.del = (c.del || 0) + 1; }
        if (!left) { order = order.filter(function (x) { return x !== id; }); cd.remove(); var hn = res.querySelector('.rfq-cnt-msgs'); if (hn) hn.textContent = order.length; return updSend(); }
        rowsRedraw(id); };
      if (!left) { vdAsk(T('هذا آخر بند في الرسالة. حذفه يستبعد هذه الشركة من الإرسال. هل تتابع؟'), { danger: true }).then(function (ok) { if (ok) gr(); }); return; }
      return gr(); } }
  res.addEventListener('keydown', function (e) { var t = e.target; if (!t.dataset || !t.dataset.rf) return; if (e.key === 'Enter') { e.preventDefault(); var ok = t.closest('tr').querySelector('[data-rs]'); if (ok) ok.click(); } else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); var cc = t.closest('tr').querySelector('[data-rc]'); if (cc) cc.click(); } });
  /* تمييز ما غيّره المستخدم بنفسه بالأصفر الخفيف: داخل النافذة فقط، لا يظهر في الرسالة المرسلة */
  function mine() { if (!J) return; var tg = function (el, on) { if (el) el.classList.toggle('rfq-mine', !!on); };
    if (step === 'items') { res.querySelectorAll('[data-hf]').forEach(function (el) { var k = el.dataset.hf; tg(el, J.o && String(J[k] || '') !== String(J.o[k] || '')); }); return; }
    if (step !== 'prep') return; var gf = $('rfq-gfoot'); tg(gf, G && G.footer !== G.f0);
    order.forEach(function (id) { var c = C[id], cd = res.querySelector('[data-card="' + id + '"]'); if (!cd) return; var q = function (f) { return cd.querySelector('[data-f=' + f + ']'); };
      tg(q('to'), c.to.join(',') !== c.aTo); tg(q('subject'), c.subject !== c.aS); tg(q('body'), c.body !== c.aB); tg(q('footer'), c.fEd || c.footer !== G.f0);
      var any = c.to.join(',') !== c.aTo || c.subject !== c.aS || c.body !== c.aB || c.fEd || c.footer !== G.f0 || c.del || Object.keys(c.ov || {}).length || (c.extra || []).some(function (x) { return x.item; }) || c.own.length || Object.keys(c.off).some(function (k) { return c.off[k]; });
      cd.classList.toggle('rfq-mail-mine', !!any); var h = cd.querySelector('.rfq-mail-h'), t = h && h.querySelector('.rfq-tag-mine');
      if (any && !t && h) h.querySelector('b').insertAdjacentHTML('afterend', '<span class="rfq-tag rfq-tag-mine">✎ ' + esc(T('عدّلتَها')) + '</span>'); else if (!any && t) t.remove(); }); }
  ['input', 'change', 'click'].forEach(function (ev) { res.addEventListener(ev, function () { setTimeout(mine, 0); }); });
  function canSend() { return order.filter(function (id) { return C[id].to.length; }).length; }
  function updSend() { var n = canSend(), s = res.querySelector('input[name=rfq-snd]:checked'), x = order.length - n; go.textContent = T('أرسل الرسائل') + ' (' + n + ')'; go.disabled = !n || !s;
    meta.innerHTML = '<b>' + esc(nMsgs(n)) + '</b>' + (x ? ' · <em>' + x + ' ' + esc(T('بلا إيميل ولن تُرسل')) + '</em>' : ''); }
  /* ---------- شعار الرسائل: تغيير الصورة وتأثيرات عليها. المعالجة في المتصفح، والصورة المعروضة هي نفسها المرسلة ---------- */
  var FX = [['none', 'الأصلي'], ['gray', 'أبيض وأسود'], ['w2b', 'الأبيض يصبح أسود'], ['b2w', 'الأسود يصبح أبيض'], ['invert', 'عكس كل الألوان'], ['black', 'أسود بالكامل'], ['white', 'أبيض بالكامل']];
  var LB = { s: [140, 36], m: [200, 56], l: [300, 84] }, lgImg = {}, lgOpen = false, lgP = null, lgT = null, lgSeq = 0, lgOut = {}, lgMsg = '';
  var lgFile = document.createElement('input'); lgFile.type = 'file'; lgFile.accept = 'image/*'; lgFile.hidden = true; d.appendChild(lgFile);
  function lgNew() { return { src: '', kid: links.logo_id || 0, fx: 'none', bg: '', ab: 0, rm: 0, sz: 'm', off: 0, out: '' }; }
  function lgSrc() { var l = G && G.lg; return l && l.src ? V.url + (V.url.indexOf('?') < 0 ? '?' : '&') + 'ajax=rfq_logo&h=' + l.src : links.logo || ''; }
  function lgPlain(l) { return !l || (!l.src && !l.off && l.fx === 'none' && !l.bg && !l.rm && l.sz === 'm'); }
  /* الصورة الأصلية على لوحة رسم موحّدة، مع معرفة هل لها خلفية بلون واحد */
  function lgBase(u) { if (!u) return Promise.reject(new Error('no logo')); if (!lgImg[u]) { lgImg[u] = new Promise(function (ok, no) { var im = new Image(); im.onload = function () {
      var w = im.naturalWidth || 600, h = im.naturalHeight || 600, k = Math.min(1200 / w, 600 / h), c = document.createElement('canvas'); c.width = Math.max(1, Math.round(w * k)); c.height = Math.max(1, Math.round(h * k));
      var x = c.getContext('2d', { willReadFrequently: true }); x.imageSmoothingQuality = 'high'; x.drawImage(im, 0, 0, c.width, c.height);
      try { var D = x.getImageData(0, 0, c.width, c.height).data, W = c.width, H = c.height, q = [0, W - 1, (H - 1) * W, H * W - 1].map(function (i) { return [D[i * 4], D[i * 4 + 1], D[i * 4 + 2], D[i * 4 + 3]]; });
        var solid = q.every(function (p) { return p[3] > 250 && Math.abs(p[0] - q[0][0]) + Math.abs(p[1] - q[0][1]) + Math.abs(p[2] - q[0][2]) < 40; }); ok({ c: c, bg: solid ? q[0] : null }); } catch (e) { no(e); } };
      im.onerror = function () { no(new Error(T('تعذّر قراءة الصورة. جرّب PNG أو JPG.'))); }; im.src = u; }); lgImg[u].catch(function () { delete lgImg[u]; }); } return lgImg[u]; }
  function lgRender(b, l, mw, mh) { var k0 = Math.min(1, Math.max(mw * 2 / b.c.width, mh * 2 / b.c.height)), s = document.createElement('canvas'); s.width = Math.max(1, Math.round(b.c.width * k0)); s.height = Math.max(1, Math.round(b.c.height * k0));
    var x = s.getContext('2d', { willReadFrequently: true }); x.imageSmoothingQuality = 'high'; x.drawImage(b.c, 0, 0, s.width, s.height); var W = s.width, H = s.height, im = x.getImageData(0, 0, W, H), D = im.data, fx = l.fx, g = l.rm ? b.bg : null, x0 = W, y0 = H, x1 = -1, y1 = -1;
    for (var i = 0, n = 0; i < D.length; i += 4, n++) { var r = D[i], gg = D[i + 1], bl = D[i + 2], a = D[i + 3];
      if (g) { var df = Math.max(Math.abs(r - g[0]), Math.abs(gg - g[1]), Math.abs(bl - g[2])), ka = Math.min(1, Math.max(0, (df - 10) / 60)); if (ka > 0 && ka < 1) { r = g[0] + (r - g[0]) / ka; gg = g[1] + (gg - g[1]) / ka; bl = g[2] + (bl - g[2]) / ka; } a *= ka; }
      if (fx === 'gray') r = gg = bl = .299 * r + .587 * gg + .114 * bl;
      else if (fx === 'invert') { r = 255 - r; gg = 255 - gg; bl = 255 - bl; }
      else if (fx === 'black') r = gg = bl = 0; else if (fx === 'white') r = gg = bl = 255;
      else if (fx === 'w2b' || fx === 'b2w') { var m = Math.max(r, gg, bl) - Math.min(r, gg, bl), t = Math.min(1, Math.max(0, 1 - (m - 24) / 40)), F = fx === 'w2b' ? Math.min : Math.max; r += (F(r, 255 - r) - r) * t; gg += (F(gg, 255 - gg) - gg) * t; bl += (F(bl, 255 - bl) - bl) * t; }
      D[i] = r; D[i + 1] = gg; D[i + 2] = bl; D[i + 3] = a; if (a > 8) { var px = n % W, py = (n - px) / W; if (px < x0) x0 = px; if (px > x1) x1 = px; if (py < y0) y0 = py; if (py > y1) y1 = py; } }
    var wn = 0, vn = 0; for (i = 0; i < D.length; i += 16) if (D[i + 3] > 128) { vn++; if (Math.min(D[i], D[i + 1], D[i + 2]) > 232) wn++; }
    x.putImageData(im, 0, 0); if (x1 < 0) { x0 = y0 = 0; x1 = W - 1; y1 = H - 1; }
    var cw = x1 - x0 + 1, ch = y1 - y0 + 1, pd = l.bg ? Math.round(Math.min(cw, ch) * .22) : 0, tw = cw + pd * 2, th = ch + pd * 2, k = Math.min(1, mw / tw, mh / th), o = document.createElement('canvas'); o.width = Math.max(1, Math.round(tw * k)); o.height = Math.max(1, Math.round(th * k));
    var y = o.getContext('2d'); y.imageSmoothingQuality = 'high'; if (l.bg) { y.fillStyle = l.bg; y.fillRect(0, 0, o.width, o.height); } y.drawImage(s, x0, y0, cw, ch, pd * k, pd * k, cw * k, ch * k); o._white = vn ? wn / vn : 0; return o; }
  function lgFit(w, h, sz) { var b = LB[sz] || LB.m, k = Math.min(b[0] / w, b[1] / h); return [Math.max(1, Math.round(w * k)), Math.max(1, Math.round(h * k))]; }
  /* الشعار كما يظهر في الرسالة */
  function lgHtml(cls) { var l = G && G.lg; if (l && l.off) return ''; if (lgPlain(l)) return links.logo ? '<img class="' + cls + '" src="' + esc(links.logo) + '" alt="">' : '';
    if (lgOut.k !== JSON.stringify([l.src, l.fx, l.bg, l.rm])) return ''; var z = lgFit(lgOut.w, lgOut.h, l.sz); return '<img class="' + cls + ' rfq-lgx" src="' + lgOut.u + '" width="' + z[0] + '" height="' + z[1] + '" style="width:' + z[0] + 'px;height:' + z[1] + 'px" alt="">'; }
  function lgDraw() { var box = $('rfq-lg'); if (!box || !G) return; var l = G.lg || lgNew(), has = !!lgSrc(), cur = lgPlain(G.lg), nm = (FX.filter(function (f) { return f[0] === l.fx; })[0] || FX[0])[1], prev = lgHtml('rfq-lg-i');
    var st = l.off ? T('الرسائل ستُرسل بدون شعار.') : !has ? T('ارفع شعارًا ليظهر في أعلى كل رسالة.') : (l.src ? T('شعار مرفوع لهذه الرسائل') : T('من ملف الشركة في قاعدة المعرفة')) + (l.fx !== 'none' ? ' · ' + T(nm) : '');
    var h = '<div class="rfq-lg-h"><span class="rfq-lg-pv">' + (l.off ? '<em>' + esc(T('بدون شعار')) + '</em>' : prev || (has ? '<i class="rfq-spin"></i>' : '<em>🏷</em>')) + '</span><span class="rfq-lg-t"><b>' + esc(T('شعار الشركة في أعلى كل رسالة')) + '</b><small>' + esc(st) + '</small></span>'
      + (has ? '<button type="button" class="btn-ghost" data-lg="open">' + esc(lgOpen ? T('إخفاء') : T('تعديل الشعار')) + '</button>' : '<button type="button" class="btn-ghost" data-lg="up">' + esc(T('ارفع شعارًا')) + '</button>') + '</div>';
    if (lgOpen && has) { var sw = [['', T('شفاف')], ['#ffffff', T('أبيض')], ['#111111', T('أسود')]], cst = l.bg && l.bg !== '#ffffff' && l.bg !== '#111111';
      h += '<div class="rfq-lg-b' + (l.off ? ' off' : '') + '"><div class="rfq-lg-g"><h4>' + esc(T('التأثير')) + '</h4><div class="rfq-lg-fx">' + FX.map(function (f) { return '<button type="button" data-lgfx="' + f[0] + '" class="' + (l.fx === f[0] ? 'on' : '') + '" aria-pressed="' + (l.fx === f[0]) + '"><span class="rfq-lg-th' + (f[0] === 'white' ? ' dk' : '') + '" data-th="' + f[0] + '"></span><small>' + esc(T(f[1])) + '</small></button>'; }).join('') + '</div></div>'
        + '<div class="rfq-lg-r"><div class="rfq-lg-g"><h4>' + esc(T('الخلفية خلف الشعار')) + '</h4><div class="rfq-lg-sw">' + sw.map(function (w) { return '<button type="button" data-lgbg="' + w[0] + '" class="' + (l.bg === w[0] ? 'on' : '') + '"><i style="' + (w[0] ? 'background:' + w[0] : '') + '"' + (w[0] ? '' : ' class="tr"') + '></i>' + esc(w[1]) + '</button>'; }).join('') + '<label class="' + (cst ? 'on' : '') + '"><input type="color" data-lgc value="' + (cst ? l.bg : '#0b8f4d') + '">' + esc(T('لون آخر')) + '</label></div></div>'
        + '<div class="rfq-lg-g"><h4>' + esc(T('الحجم')) + '</h4><div class="rfq-lg-sw">' + [['s', T('صغير')], ['m', T('متوسط')], ['l', T('كبير')]].map(function (z) { return '<button type="button" data-lgsz="' + z[0] + '" class="' + (l.sz === z[0] ? 'on' : '') + '">' + esc(z[1]) + '</button>'; }).join('') + '</div></div></div>'
        + '<label class="rfq-lg-ck" data-lgrm hidden><input type="checkbox" data-lgk="rm"' + (l.rm ? ' checked' : '') + '>' + esc(T('إزالة لون الخلفية من صورة الشعار')) + '</label>'
        + '<div class="rfq-lg-a"><button type="button" class="btn-ghost" data-lg="up">⬆ ' + esc(T('ارفع شعارًا آخر')) + '</button>' + (cur ? '' : '<button type="button" class="btn-ghost" data-lg="reset">↺ ' + esc(links.logo ? T('الرجوع لشعار ملف الشركة') : T('إزالة الشعار المرفوع')) + '</button>') + '<button type="button" class="btn-ghost" data-lg="def">' + esc(lgMsg || T('اعتمده لكل الطلبات القادمة')) + '</button></div></div>'
        + '<label class="rfq-lg-ck"><input type="checkbox" data-lgk="off"' + (l.off ? ' checked' : '') + '>' + esc(T('أرسل الرسائل بدون شعار')) + '</label>'; }
    if (has && !l.off && !l.bg) h += '<div class="rfq-lg-w" hidden><span>⚠ ' + esc(T('جزء من شعارك أبيض، ولن يظهر على خلفية الرسالة البيضاء.')) + '</span><button type="button" data-lg="w2b">' + esc(T('اجعل الأبيض أسود')) + '</button><button type="button" data-lg="dark">' + esc(T('ضع خلفية سوداء')) + '</button></div>';
    box.innerHTML = h; box.classList.toggle('rfq-mine', JSON.stringify(lgKey(G.lg)) !== JSON.stringify(lgKey(G.lg0)));
    var wb = box.querySelector('.rfq-lg-w'); if (wb) lgBase(lgSrc()).then(function (b) { if (b.bg && !l.rm) return; wb.hidden = lgRender(b, l, 200, 120)._white < .15; }).catch(function () {});
    if (lgOpen && has) lgBase(lgSrc()).then(function (b) { var rm = box.querySelector('[data-lgrm]'); if (rm) rm.hidden = !b.bg; box.querySelectorAll('[data-th]').forEach(function (t) { var f = t.dataset.th, c = lgRender(b, { fx: f, bg: '', rm: l.rm || (b.bg && f !== 'none' && f !== 'gray' && f !== 'invert' ? 1 : 0) }, 180, 76); t.innerHTML = ''; t.appendChild(c); }); }).catch(function (e) { fail(e.message); });
    res.querySelectorAll('[data-card] .rfq-pv').forEach(function (v) { if (!v.hidden) v.innerHTML = pvHtml(+v.closest('[data-card]').dataset.card); }); }
  function lgKey(l) { return lgPlain(l) ? 0 : l.off ? 1 : [l.src, l.fx, l.bg, l.rm, l.sz]; }
  /* يجهّز الصورة النهائية ويحفظها على الخادم. الإرسال ينتظر انتهاءها */
  function lgSync() { clearTimeout(lgT); var l = G && G.lg, sq = ++lgSeq; if (!l || l.off || lgPlain(l)) { if (l && !l.off) G.lg = null; lgP = null; lgDraw(); dsave(); return Promise.resolve(); }
    l.out = ''; var p = lgBase(lgSrc()).then(function (b) { if (sq !== lgSeq) return; var c = lgRender(b, l, 900, 252); lgOut = { k: JSON.stringify([l.src, l.fx, l.bg, l.rm]), u: c.toDataURL('image/png'), w: c.width, h: c.height }; lgDraw();
      return new Promise(function (r) { lgT = setTimeout(r, 350); }).then(function () { if (sq !== lgSeq) return; return new Promise(function (r) { c.toBlob(r, 'image/png'); }).then(function (bb) { return post({ action: 'rfq_logo_up' }, bb); }).then(function (j) { if (!j || !j.ok) throw new Error((j && j.error) || T('تعذّر حفظ الشعار. جرّب صورة أخرى.')); if (sq !== lgSeq) return; l.out = j.h; lgP = null; dsave(); }); }); });
    lgP = p; p.catch(function (e) { if (sq !== lgSeq) return; lgP = null; fail(e.message); }); return p; }
  function lgSet(o) { lgMsg = ''; G.lg = G.lg || lgNew(); Object.keys(o).forEach(function (k) { G.lg[k] = o[k]; }); return lgSync(); }
  function lgWait() { var l = G && G.lg; if (!l || l.off || lgPlain(l) || (l.out && !lgP)) return null; return lgP || lgSync(); }
  function lgInit() { var l = G.lg; lgSeq++; lgP = null; if (l && !l.src && l.kid !== links.logo_id) { l.kid = links.logo_id; l.out = ''; } if (l && !lgPlain(l) && !l.off) { var o = l.out; lgSync(); if (o && !l.out) l.out = ''; } else lgDraw(); }
  lgFile.addEventListener('change', function () { var fl = lgFile.files[0]; lgFile.value = ''; if (!fl || !G) return; var u = URL.createObjectURL(fl), g0 = gen;
    lgBase(u).then(function (b) { return new Promise(function (r) { b.c.toBlob(r, 'image/png'); }); }).then(function (bb) { return post({ action: 'rfq_logo_up' }, bb); }).then(function (j) { if (g0 !== gen || !G) return; if (!j || !j.ok) throw new Error((j && j.error) || T('تعذّر حفظ الشعار. جرّب صورة أخرى.')); lgOpen = true; lgSet({ src: j.h, off: 0, rm: 0 }); })
      .catch(function (e) { if (g0 === gen) fail(e.message); }).then(function () { URL.revokeObjectURL(u); delete lgImg[u]; }); });
  res.addEventListener('click', function (e) { var t = e.target.closest('[data-lg],[data-lgfx],[data-lgbg],[data-lgsz]'); if (!t || !G) return; var k = t.dataset;
    if (k.lg === 'w2b') return void lgSet({ fx: 'w2b', bg: '', ab: 0 }); if (k.lg === 'dark') return void lgSet({ bg: '#111111', ab: 0 });
    if (k.lg === 'open') { lgOpen = !lgOpen; lgDraw(); return; } if (k.lg === 'up') { lgFile.click(); return; } if (k.lg === 'reset') { G.lg = null; lgMsg = ''; lgSync(); return; }
    if (k.lg === 'def') { t.disabled = true; Promise.resolve(lgWait()).then(function () { return post({ action: 'rfq_logo_def', cfg: JSON.stringify(G.lg) }); }).then(function (j) { if (!j || !j.ok) throw new Error((j && j.error) || T('حدثت مشكلة.')); G.lg0 = j.def; lgMsg = '✓ ' + T('اعتُمد للطلبات القادمة'); lgDraw(); dsave(); }).catch(function (x) { t.disabled = false; fail(x.message); }); return; }
    if (k.lgfx) { var l = G.lg || lgNew(), o = { fx: k.lgfx }; if (l.ab) { o.bg = ''; o.ab = 0; } if (k.lgfx === 'white' && (!l.bg || l.ab || l.bg === '#ffffff')) { o.bg = '#111111'; o.ab = 1; }
      lgBase(lgSrc()).then(function (b) { if (b.bg && ['black', 'white', 'w2b', 'b2w'].indexOf(k.lgfx) >= 0) o.rm = 1; lgSet(o); }).catch(function (x) { fail(x.message); }); return; }
    if (k.lgbg != null) return void lgSet({ bg: k.lgbg, ab: 0 }); if (k.lgsz) lgSet({ sz: k.lgsz }); });
  res.addEventListener('change', function (e) { var k = e.target.dataset || {}; if (!G) return; if (k.lgk) { var o = {}; o[k.lgk] = e.target.checked ? 1 : 0; lgSet(o); } else if (k.lgc != null) lgSet({ bg: e.target.value, ab: 0 }); });
  function prep() {
    var ids = chosen(); if (!ids.length) return; step = 'prep'; go.disabled = true; loading(T('نجهّز الرسائل…'));
    post({ action: 'rfq_prep', ids: ids }).then(function (j) {
      if (!j.ok) throw new Error(j.error || T('حدثت مشكلة.')); senders = j.senders || {}; links = j;
      if (!G) { G = { atts: J.tok ? [{ tok: J.tok, name: J.file, size: J.size || 0 }] : [], footer: sign() }; G.f0 = G.footer; G.lg = j.logo_def || null; G.lg0 = j.logo_def || null; }
      order = []; j.companies.forEach(function (co) { order.push(co.id); var sj = 'Request for Quotation' + (J.title ? ': ' + J.title : ''), bd = greet(co.name) + '\n\n' + intro();
        if (!C[co.id]) C[co.id] = { name: co.name, to: co.emails, aTo: co.emails.join(','), subject: sj, body: bd, aS: sj, aB: bd, footer: G.footer, fEd: false, off: {}, own: [] };
        else { var c0 = C[co.id]; c0.name = co.name; if (c0.subject === c0.aS) c0.subject = c0.aS = sj; if (c0.body === c0.aB) c0.body = c0.aB = bd; } /* ما لم يعدّله المستخدم يتبع العنوان والموعد الجديدين */ });
      order.sort(function (a, x) { return (C[x].to.length ? 1 : 0) - (C[a].to.length ? 1 : 0); });
      var s = senders, opt = function (k, name, mail, ck, url) { return mail ? '<label class="rfq-snd"><input type="radio" name="rfq-snd" value="' + k + '"' + (ck ? ' checked' : '') + '><span><b>' + esc(name) + '</b><small dir="ltr">' + esc(mail) + '</small></span></label>'
          : '<div class="rfq-snd rfq-snd-off"><input type="radio" disabled><span><b>' + esc(name) + '</b><small>' + esc(T('غير مربوط')) + ' · <a href="' + esc(url) + '">' + esc(T('اربطه')) + '</a></small></span></div>'; };
      var sh = Object.keys(s).filter(function (k) { return k.indexOf('m:') === 0; });
      var opts = (s.company || s.personal || sh.length) ? (s.company || !sh.length ? opt('company', T('إيميل الشركة'), s.company, !s.personal, j.connect) : '') + sh.map(function (k, i) { return opt(k, T('بريد مشترك'), s[k], !s.personal && !s.company && !i); }).join('') + opt('personal', T('إيميلي الشخصي'), s.personal, !!s.personal, j.account) : '';
      var noMail = order.filter(function (id) { return !C[id].to.length; }).length;
      var h = '<div class="rfq-2 rfq-2m"><aside class="rfq-side"><div class="rfq-sec"><h3>' + esc(T('الإرسال من')) + '</h3>' + (opts ? '<div class="rfq-snds">' + opts + '</div>' : '<div class="rfq-err">' + esc(T('لا يوجد إيميل مربوط للإرسال.')) + ' <a href="' + esc(j.connect) + '">' + esc(T('اربط إيميل الشركة من التكاملات')) + '</a> · <a href="' + esc(j.account + '#uc') + '">' + esc(T('أو إيميلك من «حسابي»')) + '</a></div>') + '</div>';
      h += '<div class="rfq-lg" id="rfq-lg"></div>';
      h += '<div class="rfq-sec rfq-glob"><div class="rfq-sec-h"><h3>' + esc(T('للجميع')) + '</h3><button type="button" class="btn-ghost rfq-ai" data-act="ai">✦ ' + esc(T('صياغة بالذكاء الاصطناعي')) + '</button></div>'
        + '<div class="rfq-lb">' + esc(T('مرفقات لكل الرسائل')) + '<div class="rfq-atts" id="rfq-gatt"></div></div>'
        + '<label class="rfq-lb">' + esc(T('نص يُضاف في آخر كل الرسائل')) + '<textarea class="rfq-in" rows="3" dir="auto" id="rfq-gfoot" dir="auto">' + esc(G.footer) + '</textarea></label></div>';
      h += '</aside><div class="rfq-main"><div class="rfq-sec"><h3>' + esc(T('رسالة لكل شركة')) + ' <small>' + order.length + (noMail ? ' · ' + noMail + ' ' + esc(T('بلا إيميل')) : '') + '</small></h3><p class="rfq-hint">' + esc(T('كل شركة تصلها رسالة مستقلة بالبنود المطلوبة منها فقط. يمكنك تعديل أي رسالة أو مرفقاتها أو نصها الختامي.')) + '</p>'
        + order.map(function (id, k) { return card(id, k === 0); }).join('') + '</div></div></div>';
      res.innerHTML = h; drawG(); lgInit(); back.textContent = T('رجوع'); setStep(2); updSend(); mine(); dsave(true);
    }).catch(function (e) { drawItems(); fail(e.message); });
  }
  res.addEventListener('input', function (e) {
    var t = e.target; if (t.id === 'rfq-gfoot') { G.footer = t.value; order.forEach(function (id) { if (!C[id].fEd) { C[id].footer = G.footer; var x = res.querySelector('[data-f=footer][data-cid="' + id + '"]'); if (x) x.value = G.footer; } }); return; }
    var fd = t.dataset.f, id = t.dataset.cid; if (!fd || !C[id]) return; var c = C[id];
    if (fd === 'to') { var okM = /^[^@\s]+@[^@\s.]+(\.[^@\s.]+)+$/, ws0 = t.value.split(/[,;،؛\s]+/).map(function (x) { return x.trim().toLowerCase(); }).filter(Boolean); c.to = ws0.filter(function (x) { return okM.test(x); }); c.bad = ws0.filter(function (x) { return !okM.test(x); }); toBad(t, c); var cd = res.querySelector('[data-card="' + id + '"]'), h = cd && cd.querySelector('.rfq-mail-to'); if (h) h.textContent = c.to.join(', '); if (cd) cd.classList.toggle('rfq-mail-x', !c.to.length); updSend(); }
    else if (fd === 'footer') { c.footer = t.value; if (!c.fEd) { c.fEd = true; refresh(id); } }
    else c[fd] = t.value;
  });
  function toBad(t, c) { var p = t.parentNode.querySelector('.vd-ferr'), b = c.bad || []; t.classList.toggle('rfq-bad', b.length > 0); if (!b.length) { t.removeAttribute('aria-invalid'); if (p) p.remove(); return; } t.setAttribute('aria-invalid', 'true'); if (!p) { p = document.createElement('span'); p.className = 'vd-ferr'; p.setAttribute('role', 'alert'); t.insertAdjacentElement('afterend', p); } p.textContent = T('عنوان غير صحيح: %s').replace('%s', b.join(', ')); }
  function refresh(id) { var el = res.querySelector('[data-card="' + id + '"]'); if (!el) return; var op = el.open, foc = document.activeElement && document.activeElement.dataset ? document.activeElement.dataset.f : null;
    el.outerHTML = card(id, op); if (foc) { var x = res.querySelector('[data-card="' + id + '"] [data-f="' + foc + '"]'); if (x) { x.focus(); var L = x.value.length; try { x.setSelectionRange(L, L); } catch (er) {} } } }
  function upload(file, cb) { var w = document.createElement('span'); w.className = 'rfq-at'; w.textContent = T('نرفع…') + ' ' + file.name; return post({ action: 'rfq_att' }, file).then(function (j) { if (!j.ok) throw new Error(j.error); cb({ tok: j.tok, name: j.name, size: j.size }); }).catch(function (e) { fail(e.message || T('تعذّر رفع الملف.')); }); }
  picker.addEventListener('change', function () { var fl = picker.files[0], who = pickFor; picker.value = ''; if (!fl) return;
    upload(fl, function (a) { a.mine = true; setTimeout(mine, 0); if (who === 'g') { G.atts.push(a); drawG(); order.forEach(function (id) { var x = res.querySelector('[data-atts="' + id + '"]'); if (x) x.innerHTML = cardAtt(id); }); } else { C[who].own.push(a); var x = res.querySelector('[data-atts="' + who + '"]'); if (x) x.innerHTML = cardAtt(who); } }); });
  function act(a, e) { var k = a.dataset.act, id = a.dataset.cid;
    if (k === 'retry') return retry();
    if (k === 'addg' || k === 'addo') { pickFor = k === 'addg' ? 'g' : id; picker.click(); return; }
    if (k === 'rmg') { G.atts = G.atts.filter(function (x) { return x.tok !== a.dataset.tok; }); drawG(); order.forEach(function (i) { var x = res.querySelector('[data-atts="' + i + '"]'); if (x) x.innerHTML = cardAtt(i); }); return; }
    if (k === 'rmo') { C[id].own = C[id].own.filter(function (x) { return x.tok !== a.dataset.tok; }); res.querySelector('[data-atts="' + id + '"]').innerHTML = cardAtt(id); return; }
    if (k === 'tog') { C[id].off[a.dataset.tok] = !a.checked; a.closest('.rfq-at').classList.toggle('off', !a.checked); return; }
    if (k === 'useg') { e.preventDefault(); C[id].footer = G.footer; C[id].fEd = false; refresh(id); return; }
    if (k === 'ai') { var ed0 = order.filter(function (i) { return C[i].subject !== C[i].aS || C[i].body !== C[i].aB; });
      if (ed0.length && !a.dataset.go) { vdAsk(T('عدّلتَ %s، والصياغة الجديدة ستحل محل ما كتبته. هل تتابع؟').replace('%s', vdN(ed0.length, 'msg')), { ok: T('استبدل النصوص') }).then(function (y) { if (y) { a.dataset.go = 1; act(a, e); delete a.dataset.go; } }); return; }
      a.disabled = true; var o = a.textContent; a.textContent = T('نصيغ…');
      post({ action: 'rfq_draft', title: J.title || '', client: J.client || '', deadline: J.deadline || '', lang: 'en', items: J.items.map(function (x) { return x.item + (x.qty ? ' × ' + x.qty : ''); }).join('; ') })
        .then(function (j) { if (!j.ok) throw new Error(j.error); order.forEach(function (i) { if (j.subject) C[i].subject = C[i].aS = j.subject; C[i].body = C[i].aB = greet(C[i].name) + '\n\n' + j.body; refresh(i); }); if (j.note && window.fxToast) fxToast(j.note, 'success'); })
        .catch(function (er) { fail(er.message || T('حدثت مشكلة.')); }).then(function () { a.disabled = false; a.textContent = o; }); }
  }
  go.addEventListener('click', function () { if (step === 'items') { if (!String(J.title || '').trim()) { var ti = res.querySelector('[data-hf=title]'); fail(T('اكتب عنوان الطلب أولًا.')); if (ti) { ti.focus(); ti.classList.add('rfq-bad'); } return; } if (res.querySelector('.rfq-ed')) { fail(T('احفظ البند الذي تعدّله أولًا.')); var q = res.querySelector('.rfq-ed input'); if (q) q.focus(); return; } return prep(); } if (step === 'prep') { var ed = order.filter(function (id) { return C[id].edk; })[0]; if (ed) { fail(T('احفظ البند الذي تعدّله أولًا.')); var dc = res.querySelector('[data-card="' + ed + '"]'); if (dc) { dc.open = true; var q2 = dc.querySelector('.rfq-tr-ed input'); if (q2) q2.focus(); } return; } var bt = order.filter(function (id) { return (C[id].bad || []).length; })[0]; if (bt) { var bc = res.querySelector('[data-card="' + bt + '"]'); fail(T('صحّح عناوين البريد المعلّمة بالأحمر أو احذفها قبل الإرسال.')); if (bc) { bc.open = true; bc.querySelector('[data-f=to]').focus(); } return; } return send(); } });
  function send() {
    var sn = res.querySelector('input[name=rfq-snd]:checked'); if (!sn) return; var lw = lgWait(); if (lw) { go.disabled = true; lw.then(function () { updSend(); if (step === 'prep') send(); }, function () { updSend(); }); return; }
    sendWith = sn.value; var lgo = G.lg ? { off: G.lg.off, out: G.lg.out, sz: G.lg.sz } : {};
    plan = order.filter(function (id) { return C[id].to.length; }).map(function (id) { var c = C[id]; return { id: id, name: c.name, to: c.to, subject: c.subject, body: c.body, footer: c.footer, logo: lgo, items: itemsOf(id).filter(function (x) { return x.item; }).map(function (x) { return { item: x.item, qty: x.qty, spec: x.spec }; }), atts: G.atts.filter(function (a) { return !c.off[a.tok]; }).map(function (a) { return a.tok; }).concat(c.own.map(function (a) { return a.tok; })) }; });
    if (!plan.length) return; step = 'sending'; busy = true; go.disabled = true; back.hidden = true; setStep(3); meta.textContent = '';
    res.innerHTML = '<div class="rfq-prog"><div class="rfq-prog-h"><b id="rfq-pt">' + esc(T('نرسل الرسائل…')) + '</b><span id="rfq-pn" dir="ltr">0 / ' + plan.length + '</span></div><div class="rfq-bar"><i id="rfq-pb"></i></div></div>'
      + '<ul class="rfq-rc">' + plan.map(function (p) { return '<li data-pr="' + p.id + '" class="wait"><div class="rfq-rc-h"><span class="rfq-ps"></span><b>' + esc(p.name) + '</b><small>' + esc(nItems(p.items.length)) + '</small></div><span class="rfq-pm" dir="ltr">' + esc(p.to.join(', ')) + '</span></li>'; }).join('') + '</ul><div id="rfq-after"></div>';
    var body = { action: 'rfq_begin', draft_id: did, sender: sendWith, total: plan.length, title: J.title || '', client: J.client || '', deadline: J.deadline || '', file_tok: J.tok || '', items: JSON.stringify(J.items.filter(function (x) { return x.item && !x.fresh; }).map(function (x) { return { item: x.item, qty: x.qty, spec: x.spec }; })) };
    (rid ? Promise.resolve({ ok: true, id: rid }) : post(body)).then(function (j) { if (!j.ok) throw new Error(j.error || T('حدثت مشكلة.')); rid = j.id; return run(plan); })
      .catch(function (e) { busy = false; errMsg = e.message || T('حدثت مشكلة.'); finish(); });
  }
  var R0 = {}, errMsg = '';
  function run(list) {
    var i = 0, ok = 0;
    function mark(p, r) { R0[p.id] = r; var li = res.querySelector('[data-pr="' + p.id + '"]'); if (!li) return; li.className = r.ok ? 'ok' : 'bad';
      li.querySelector('.rfq-pm').innerHTML = r.ok ? esc((r.to || p.to).join(', ')) + (r.atts ? ' · 📎 ' + r.atts : '') : '<span class="rfq-pe" dir="auto">' + esc(r.error || T('تعذّر الإرسال')) + '</span>'; }
    function next() {
      var done = Object.keys(R0).filter(function (k) { return R0[k] && R0[k].ok; }).length;
      res.querySelector('#rfq-pn').textContent = done + ' / ' + plan.length; res.querySelector('#rfq-pb').style.width = Math.round(100 * done / plan.length) + '%';
      if (i >= list.length) return finish();
      var p = list[i++], li = res.querySelector('[data-pr="' + p.id + '"]'); if (li) li.className = 'run';
      return post({ action: 'rfq_send_one', rfq_id: rid, sender: sendWith, p: JSON.stringify(p) }).then(function (j) { mark(p, j.ok ? j.r : { ok: false, error: j.error }); }, function () { mark(p, { ok: false, error: T('تعذّر الاتصال، أعد المحاولة.') }); }).then(next);
    }
    return next();
  }
  function finish() {
    busy = false; var bad = plan.filter(function (p) { return !(R0[p.id] && R0[p.id].ok); }), okN = plan.length - bad.length;
    post({ action: 'rfq_finish', rfq_id: rid }).then(function (j) { if (j && j.kept === false) rid = 0; if (!(j && j.draft)) did = 0; draw(); }, draw);
    function draw() {
      var t = res.querySelector('#rfq-pt'); if (t) t.innerHTML = okN ? esc(T('أُرسلت')) + ' <bdi dir="ltr">' + okN + ' / ' + plan.length + '</bdi>' : esc(T('لم تُرسل أي رسالة'));
      var pg = res.querySelector('.rfq-prog'); if (pg) pg.classList.add(bad.length ? (okN ? 'part' : 'fail') : 'done');
      res.querySelector('#rfq-after').innerHTML = (errMsg ? '<div class="rfq-err">' + esc(errMsg) + '</div>' : '') + '<div class="rfq-after">' + (bad.length ? '<button type="button" class="btn-primary" data-act="retry">' + esc(T('أعد إرسال ما تعذّر')) + ' (' + bad.length + ')</button>' : '')
        + (rid && okN ? '<button type="button" class="btn-ghost" data-rfqh-open="' + rid + '">' + esc(T('عرض في التسعيرات السابقة')) + '</button>' : '') + '</div>';
      setStep(3, !bad.length); go.hidden = true; back.hidden = false; back.disabled = false; back.textContent = T('طلب جديد'); step = 'end'; errMsg = ''; if (cls) cls.textContent = T('إغلاق');
    }
  }
  function retry() { var bad = plan.filter(function (p) { return !(R0[p.id] && R0[p.id].ok); }); if (!bad.length) return; busy = true; back.hidden = true; step = 'sending'; setStep(3);
    errMsg = ''; res.querySelector('#rfq-after').innerHTML = ''; var pg = res.querySelector('.rfq-prog'); if (pg) pg.className = 'rfq-prog'; res.querySelector('#rfq-pt').textContent = T('نرسل الرسائل…');
    (rid ? Promise.resolve() : post({ action: 'rfq_begin', draft_id: did, sender: sendWith, total: plan.length, title: J.title || '', client: J.client || '', deadline: J.deadline || '', file_tok: J.tok || '', items: JSON.stringify(J.items.filter(function (x) { return x.item && !x.fresh; }).map(function (x) { return { item: x.item, qty: x.qty, spec: x.spec }; })) }).then(function (j) { if (!j.ok) throw new Error(j.error || T('حدثت مشكلة.')); rid = j.id; }))
      .then(function () { return run(bad); }).catch(function (e) { busy = false; errMsg = e.message || T('حدثت مشكلة.'); finish(); }); }
  back.addEventListener('click', function (e) { if (step === 'end') { e.stopImmediatePropagation(); reset(); } }, true);
})();


/* التسعيرات السابقة: سجل الطلبات، مقارنة العروض، والترسية */
(function () {
  var d = document.getElementById('vd-rfqh'), b = document.getElementById('vd-rfqh-btn'); if (!d || !b) return;
  var V = window.VD || {}, R = V.R || {}, T = function (k) { return R[k] || k; }, body = document.getElementById('rfqh-body'), sub = document.getElementById('rfqh-sub'), sub0 = sub ? sub.textContent : '';
  var esc = function (x) { return String(x == null ? '' : x).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var ST = { waiting: T('بانتظار الردود'), quoted: T('وصلت عروض'), won: T('تمت الترسية'), lost: T('لم تُرسَ'), closed: T('مغلق'), draft: T('مسودة') };
  var SL = { analyzing: T('يُحلَّل الملف…'), failed: T('تعذّر التحليل'), items: T('البنود والشركات'), prep: T('مراجعة الرسائل') };
  var CUR = ['SAR', 'USD', 'EUR', 'AED', 'EGP', 'KWD', 'QAR', 'BHD', 'OMR', 'GBP'];
  var lang = document.documentElement.lang || 'ar', EN = lang === 'en', RTL = document.documentElement.dir === 'rtl';
  var list = [], q = '', fs = '', sort = 'new', cur = null, canDel = true, tot = 0, sum = { cnt: {}, sent: 0, replied: 0 }, stale = false, lSeq = 0, qT = 0;
  var nIt = function (n) { return n + ' ' + (EN ? (n === 1 ? 'item' : 'items') : (n >= 3 && n <= 10 ? 'بنود' : 'بند')); }, nCo = function (n) { return EN ? (n === 1 ? 'company' : 'companies') : (n >= 3 && n <= 10 ? 'شركات' : 'شركة'); };
  var num = function (v) { return Number(v).toLocaleString('en-US', { maximumFractionDigits: 3 }); };
  var money = function (b) { return b ? '<bdi dir="ltr">' + num(b.v) + (b.cur ? ' ' + esc(b.cur) : '') + '</bdi>' : ''; };
  var dOnly = function (s) { var x = new Date(String(s).replace(' ', 'T') + 'Z'); return isNaN(x) ? s : x.toLocaleDateString(lang, { day: 'numeric', month: 'short', year: 'numeric' }); };
  var dt = function (s) { var x = new Date(String(s).replace(' ', 'T') + 'Z'); return isNaN(x) ? s : dOnly(s) + ' · ' + x.toLocaleTimeString(lang, { hour: '2-digit', minute: '2-digit' }); };
  var ago = function (s) { var x = new Date(String(s).replace(' ', 'T') + 'Z'), m = Math.round((Date.now() - x) / 60000); if (isNaN(m)) return ''; if (m < 60) return EN ? Math.max(1, m) + 'm ago' : 'منذ ' + Math.max(1, m) + ' د'; var h = Math.round(m / 60); if (h < 24) return EN ? h + 'h ago' : 'منذ ' + h + ' س'; var dd = Math.round(h / 24); return EN ? dd + 'd ago' : 'منذ ' + dd + ' يوم'; };
  /* آخر موعد: نصّ من الملف، نحوّله لتاريخ إن أمكن */
  function dl(s) { if (!s) return null; var m = String(s).match(/(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})|(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})/), x = m ? (m[1] ? new Date(+m[1], m[2] - 1, +m[3]) : new Date(+m[6], m[5] - 1, +m[4])) : new Date(s);
    if (isNaN(x)) return { raw: s }; var t = new Date(); t.setHours(0, 0, 0, 0); return { raw: s, date: x, days: Math.round((x - t) / 864e5) }; }
  function dlBadge(s, open) { var x = dl(s); if (!x) return '<span class="rfqh-mute">-</span>'; if (!x.date) return '<span dir="auto">' + esc(x.raw) + '</span>';
    var lbl = x.date.toLocaleDateString(lang, { day: 'numeric', month: 'short' }), tag = '';
    if (open) { if (x.days < 0) tag = '<em class="rfqh-dl-x">' + esc(T('فات الموعد')) + '</em>'; else if (x.days === 0) tag = '<em class="rfqh-dl-w">' + esc(T('اليوم')) + '</em>'; else if (x.days <= 3) tag = '<em class="rfqh-dl-w">' + esc(EN ? 'in ' + x.days + 'd' : 'بعد ' + x.days + ' يوم') + '</em>'; else tag = '<em class="rfqh-dl-n">' + esc(EN ? 'in ' + x.days + 'd' : 'بعد ' + x.days + ' يوم') + '</em>'; }
    return '<span class="rfqh-dl">' + esc(lbl) + tag + '</span>'; }
  var isOpen = function (st) { return st === 'waiting' || st === 'quoted'; };
  var pill = function (st) { return '<span class="rfqh-st rfqh-st-' + esc(st) + '"><i></i>' + esc(ST[st] || st) + '</span>'; };
  var ini = function (n) { return esc(String(n || '?').trim().charAt(0).toUpperCase()); };
  function api(qs) { return fetch(V.url + (V.url.indexOf('?') < 0 ? '?' : '&') + qs, { credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function post(o) { var fd = new FormData(); fd.append('_csrf', V.csrf); Object.keys(o).forEach(function (k) { fd.append(k, o[k]); }); return fetch(V.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': V.csrf } }).then(function (r) { return r.json(); }).catch(function () { return { ok: false, error: T('تعذّر الاتصال، أعد المحاولة.') }; }); }
  function toast(m, ms) { d.querySelectorAll('.rfqh-toast').forEach(function (x) { x.remove(); }); var t = document.createElement('div'); t.className = 'rfqh-toast'; t.setAttribute('role', 'status'); t.textContent = m; d.appendChild(t); setTimeout(function () { t.classList.add('on'); }, 10); setTimeout(function () { t.classList.remove('on'); setTimeout(function () { t.remove(); }, 300); }, ms || 1800); }
  /* حركة الانتقال بين القائمة وتفاصيل الطلب */
  var vw = null, mvT = null;
  function mv(to) { if (vw === to) return; var c = to === 'l' && vw ? 'rfq-bwd' : 'rfq-fwd'; vw = to; d.classList.remove('rfq-fwd', 'rfq-bwd'); void d.offsetWidth; d.classList.add(c); clearTimeout(mvT); mvT = setTimeout(function () { d.classList.remove('rfq-fwd', 'rfq-bwd'); }, 900); }
  function sk() { body.innerHTML = '<div class="rfqh-kpi5">' + '<div class="rfqh-sk s"></div>'.repeat(5) + '</div>' + '<div class="rfqh-sk"></div>'.repeat(4); }
  function err() { d.classList.remove('rfqh-one'); body.innerHTML = '<div class="rfqh-empty"><span class="rfqh-empty-ic">⚠️</span><b>' + esc(T('تعذّر التحميل.')) + '</b><button type="button" class="btn-ghost" data-rfqh-retry>' + esc(T('حاول مرة أخرى')) + '</button></div>'; }
  function lq(x) { return 'ajax=rfqs&q=' + encodeURIComponent(q.trim()) + '&st=' + fs + '&so=' + sort + x; }
  function load(then) { sk(); if (then) then(); var s = ++lSeq; api(lq('&n=' + Math.min(300, Math.max(50, list.length)))).then(function (j) { if (s !== lSeq) return; if (!j.ok) throw 0; list = j.items; tot = j.n; sum = j.sum; stale = false; if (!then) drawList(); }).catch(function () { if (s !== lSeq) return; if (then) stale = true; else err(); }); }
  // بحث أو تصفية أو ترتيب: الصفوف وحدها، ويبقى التركيز في خانة البحث
  function find() { var s = ++lSeq, box = document.getElementById('rfqh-list'); if (box) box.setAttribute('aria-busy', 'true'); return api(lq('')).then(function (j) { if (s !== lSeq) return; if (!j.ok) throw 0; list = j.items; tot = j.n; sum = j.sum || sum; rows(); }).catch(function () { if (s === lSeq) rows(true); }); }
  function more() { var s = ++lSeq, b0 = body.querySelector('[data-rfqh-more]'); if (b0) b0.disabled = true; return api(lq('&off=' + list.length)).then(function (j) { if (s !== lSeq) return; if (!j.ok) throw 0; var h = {}; list.forEach(function (x) { h[x.id] = 1; }); list = list.concat(j.items.filter(function (x) { return !h[x.id]; })); tot = j.items.length ? j.n : list.length; rows(); }).catch(function () { if (s !== lSeq) return; if (b0) b0.disabled = false; toast(T('تعذّر التحميل.'), 3500); }); }

  /* ---------- القائمة ---------- */
  function drawList() {
    cur = null; d.classList.remove('rfqh-one'); if (sub) sub.textContent = sub0;
    var all = Object.keys(sum.cnt).reduce(function (n, k) { return n + sum.cnt[k]; }, 0);
    if (!all) { body.innerHTML = '<div class="rfqh-empty"><b>' + esc(T('لا توجد تسعيرات سابقة بعد')) + '</b><span>' + esc(T('أرسل أول طلب تسعير من زر «تسعير RFQ»، وسيظهر هنا.')) + '</span><button type="button" class="btn-primary" data-rfqh-new>' + esc(T('تسعير RFQ')) + '</button></div>'; return; }
    var cnt = sum.cnt, sentCos = sum.sent, repCos = sum.replied, sentN = all - (cnt.draft || 0);
    var openN = (cnt.waiting || 0) + (cnt.quoted || 0), rate = sentCos ? Math.round(100 * repCos / sentCos) : 0, closedN = (cnt.won || 0) + (cnt.lost || 0), winR = closedN ? Math.round(100 * (cnt.won || 0) / closedN) : null;
    var k = function (v, l, s2, cls) { return '<div class="rfqh-k' + (cls ? ' ' + cls : '') + '"><span>' + esc(l) + '</span><b>' + v + '</b>' + (s2 ? '<small>' + s2 + '</small>' : '') + '</div>'; };
    var h = '<div class="rfq-2 rfqh-2l"><aside class="rfq-side"><div class="rfqh-kpi5">' + k(sentN, T('كل الطلبات'), esc(T('مفتوحة')) + ': ' + openN + (cnt.draft ? ' · ' + esc(T('مسودات')) + ': ' + cnt.draft : ''))
      + k(cnt.waiting || 0, T('بانتظار الردود'), '', 'w') + k(cnt.quoted || 0, T('وصلت عروض'), '', 'q')
      + k(cnt.won || 0, T('تمت الترسية'), winR == null ? '' : esc(T('نسبة الترسية')) + ': ' + winR + '%', 'g')
      + k(rate + '%', T('نسبة الردود'), '<bdi dir="ltr">' + repCos + ' / ' + sentCos + '</bdi> ' + esc(nCo(sentCos)), '') + '</div>';
    var tools = '<div class="rfqh-tools"><label class="rfqh-q"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input type="search" id="rfqh-q" placeholder="' + esc(T('ابحث بعنوان الطلب أو العميل أو الشركة')) + '" value="' + esc(q) + '"></label>'
      + '<select id="rfqh-sort" class="rfqh-sel" aria-label="' + esc(T('ترتيب الطلبات')) + '"><option value="new">' + esc(T('الأحدث أولًا')) + '</option><option value="old">' + esc(T('الأقدم أولًا')) + '</option><option value="dl">' + esc(T('أقرب موعد')) + '</option></select>'
      + (window.VD && VD.mng ? '<button type="button" class="btn-ghost rfqh-exp" data-rfqh-csv>⬇ ' + esc(T('تصدير CSV')) + '</button>' : '') + '</div>';
    h += '<div class="rfqh-seg"><button type="button" data-fs="" aria-pressed="' + (fs === '') + '"' + (fs === '' ? ' class="on"' : '') + '>' + esc(T('الكل')) + ' <b>' + all + '</b></button>'
      + Object.keys(ST).map(function (s2) { return '<button type="button" data-fs="' + s2 + '" aria-pressed="' + (fs === s2) + '"' + (fs === s2 ? ' class="on"' : '') + (cnt[s2] ? '' : ' disabled') + '><i class="rfqh-dot-' + s2 + '"></i>' + esc(ST[s2]) + ' <b>' + (cnt[s2] || 0) + '</b></button>'; }).join('') + '</div></aside><div class="rfq-main">' + tools
      + '<div class="rfqh-tbl"><div class="rfqh-th"><span>' + esc(T('طلب التسعير')) + '</span><span>' + esc(T('الشركات')) + '</span><span>' + esc(T('الردود')) + '</span><span>' + esc(T('أفضل عرض')) + '</span><span>' + esc(T('آخر موعد')) + '</span><span>' + esc(T('الحالة')) + '</span></div><div id="rfqh-list"></div></div></div></div>';
    mv('l'); body.innerHTML = h; document.getElementById('rfqh-sort').value = sort; rows();
    document.getElementById('rfqh-q').addEventListener('input', function (e) { q = e.target.value; clearTimeout(qT); qT = setTimeout(find, 250); });
    document.getElementById('rfqh-sort').addEventListener('change', function (e) { sort = e.target.value; find(); });
  }
  function rows(bad) {
    var box = document.getElementById('rfqh-list'); if (!box) return; var it = list; box.removeAttribute('aria-busy');
    if (bad) { box.innerHTML = '<div class="rfqh-empty"><b>' + esc(T('تعذّر التحميل.')) + '</b><button type="button" class="btn-ghost" data-rfqh-again>' + esc(T('حاول مرة أخرى')) + '</button></div>'; return; }
    box.innerHTML = it.length ? it.map(function (r) {
      var rp = r.sent ? Math.round(100 * (r.replied || 0) / r.sent) : 0;
      if (r.status === 'draft') { var sn = { analyzing: 1, failed: 1, items: 2, prep: 3 }[r.step] || 1;
        return '<div class="rfqh-tr rfqh-dr" data-rid="' + r.id + '" data-draft="1">'
          + '<span class="rfqh-c1"><span class="rfqh-ic rfqh-ic-d">✎</span><span class="rfqh-main"><b>' + esc(r.title || r.file || T('طلب بدون عنوان')) + '</b><small>' + [r.client ? '<bdi>' + esc(r.client) + '</bdi>' : '', r.title && r.file ? '<bdi>' + esc(r.file) + '</bdi>' : '', '<bdi title="' + esc(dt(r.at)) + '">' + esc(ago(r.at)) + '</bdi>', r.by ? '<bdi>' + esc(r.by) + '</bdi>' : '', r.items ? '<bdi>' + esc(nIt(r.items)) + '</bdi>' : ''].filter(Boolean).join(' · ') + '</small></span></span>'
          + '<span class="rfqh-c2 rfqh-dsteps" data-l="' + esc(T('وقف عند')) + '"><span class="rfqh-dbar">' + [1, 2, 3].map(function (i) { return '<i class="' + (i < sn ? 'done' : i === sn ? 'on' : '') + '"></i>'; }).join('') + '</span><small class="' + (r.step === 'failed' ? 'bad' : '') + '">' + esc(SL[r.step] || SL.items) + '</small></span>'
          + '<span class="rfqh-c3"></span><span class="rfqh-c4"></span>'
          + '<span class="rfqh-c5" data-l="' + esc(T('آخر موعد')) + '">' + dlBadge(r.deadline, true) + '</span>'
          + '<span class="rfqh-c6 rfqh-dact">' + pill('draft') + '<button type="button" class="rfqh-go" aria-label="' + esc(T('أكمل') + ' ' + (r.title || r.file || T('طلب بدون عنوان'))) + '">' + esc(T('أكمل')) + ' ' + (RTL ? '←' : '→') + '</button><button type="button" class="rfqh-ddel" title="' + esc(T('احذف المسودة')) + '" aria-label="' + esc(T('احذف المسودة') + ' ' + (r.title || r.file || '')) + '" data-ddel="' + r.id + '">✕</button></span></div>'; }
      return '<button type="button" class="rfqh-tr" data-rid="' + r.id + '">'
        + '<span class="rfqh-c1"><span class="rfqh-ic">RFQ</span><span class="rfqh-main"><b>' + esc(r.title || r.file || T('طلب بدون عنوان')) + '</b><small>' + [r.client ? '<bdi>' + esc(r.client) + '</bdi>' : '', '<bdi title="' + esc(dt(r.at)) + '">' + esc(ago(r.at)) + '</bdi>', r.by ? '<bdi>' + esc(r.by) + '</bdi>' : '', '<bdi>' + esc(nIt(r.items)) + '</bdi>'].filter(Boolean).join(' · ') + '</small></span></span>'
        + '<span class="rfqh-c2" data-l="' + esc(T('الشركات')) + '"><span class="rfqh-avs">' + r.cos.slice(0, 4).map(function (c) { return '<i title="' + esc(c) + '">' + ini(c) + '</i>'; }).join('') + (r.total > 4 ? '<i class="more">+' + (r.total - 4) + '</i>' : '') + '</span></span>'
        + '<span class="rfqh-c3" data-l="' + esc(T('الردود')) + '"><span class="rfqh-prog"><i style="width:' + rp + '%"></i></span><small><bdi dir="ltr">' + (r.replied || 0) + ' / ' + r.sent + '</bdi>' + (r.sent < r.total ? ' · <em>' + (r.total - r.sent) + ' ' + esc(T('لم يُرسل')) + '</em>' : '') + '</small></span>'
        + '<span class="rfqh-c4" data-l="' + esc(T('أفضل عرض')) + '">' + (r.winner ? '<span class="rfqh-win">🏆 ' + esc(r.winner) + '</span>' : r.best ? '<b>' + money(r.best) + '</b><small>' + esc(r.best.name) + '</small>' : '<span class="rfqh-mute">-</span>') + '</span>'
        + '<span class="rfqh-c5" data-l="' + esc(T('آخر موعد')) + '">' + dlBadge(r.deadline, isOpen(r.status)) + '</span>'
        + '<span class="rfqh-c6">' + pill(r.status) + '</span></button>'; }).join('')
      : '<div class="rfqh-empty"><b>' + esc(T('لا توجد نتائج مطابقة')) + '</b><button type="button" class="btn-ghost" data-rfqh-clear>' + esc(T('امسح البحث والتصفية')) + '</button></div>';
    if (it.length && it.length < tot) box.insertAdjacentHTML('beforeend', '<div class="rfqh-more"><button type="button" class="btn-ghost" data-rfqh-more>' + esc(V.L.more) + '</button> <small><bdi dir="ltr">' + it.length + ' / ' + tot + '</bdi></small></div>');
    if (window.vdRq) vdRq.list(list, HX);
  }
  /* ما تحتاجه أدوات المقارنة (vendors-rfq.js) من هذه النافذة */
  var HX = { body: body, post: post, api: api, toast: toast, isOpen: isOpen, dl: dlBadge, rows: rows, qty: function (v) { return qQty(v); }, apply: function (j) { qApply(j); } };
  function csv() { // كل نتائج البحث، لا المعروض فقط
    var b0 = body.querySelector('[data-rfqh-csv]'); if (b0) b0.disabled = true;
    api(lq('&all=1')).then(function (j) { if (!j.ok) throw 0; csvOut(j.items); }).catch(function () { toast(T('تعذّر التحميل.'), 3500); }).then(function () { if (b0) b0.disabled = false; });
  }
  function csvOut(items) {
    var c = function (v) { v = String(v == null ? '' : v); if (/^[=+\-@\t\r]/.test(v) && !/^[+-]?[\d\s().,]+$/.test(v)) v = "'" + v; /* لا تُنفَّذ كصيغة في Excel */ return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
    var lines = [[T('طلب التسعير'), T('العميل'), T('التاريخ'), T('أرسله'), T('البنود'), T('أُرسل'), T('إجمالي الشركات'), T('الردود'), T('أفضل عرض'), T('العملة'), T('رسا على'), T('آخر موعد'), T('الحالة')].map(c).join(',')];
    items.forEach(function (r) { lines.push([r.title || r.file, r.client, dt(r.at), r.by, r.items, r.sent, r.total, r.replied || 0, r.best ? r.best.v : '', r.best ? r.best.cur : '', r.winner, r.deadline, ST[r.status] || r.status].map(c).join(',')); });
    var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\ufeff' + lines.join('\n')], { type: 'text/csv;charset=utf-8' })); a.download = 'rfq-history.csv'; a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
  }

  /* ---------- تفاصيل الطلب ---------- */
  var oSeq = 0; // رد متأخر لطلب سابق لا يُعرض فوق الطلب المفتوح
  function open1(id) { var r0 = list.filter(function (x) { return String(x.id) === String(id); })[0]; if (r0 && r0.status === 'draft' && window.vdRfqResume) { d.close(); return window.vdRfqResume(+id); } sk(); var s = ++oSeq; api('ajax=rfq&id=' + id).then(function (j) { if (s !== oSeq) return; if (!j.ok) throw 0; if (j.r.status === 'draft' && window.vdRfqResume) { d.close(); return window.vdRfqResume(+id); } cur = j.r; ordFor = 0; canDel = !!j.can_del; vdUrl('r', cur.id); drawOne(); }).catch(err); }
  function sync() { stale = true; list.forEach(function (x) { if (x.id !== cur.id) return; x.status = cur.status; var rs = cur.results; x.replied = rs.filter(function (c) { return c.reply === 'replied'; }).length;
    var w = rs.filter(function (c) { return c.award; })[0]; var wn = rs.filter(function (c) { return c.award; }).length; x.winner = w ? w.name + (wn > 1 ? ' +' + (wn - 1) : '') : ''; var bst = null, cs = {}; rs.forEach(function (c) { if (c.reply === 'replied' && c.price !== '' && c.price != null) { cs[c.cur || 'SAR'] = 1; var v = +c.price; if (!bst || v < bst.v) bst = { v: v, cur: c.cur || '', name: c.name }; } }); x.best = Object.keys(cs).length > 1 ? null : bst; }); }
  /* مجموع البنود لا يطابق السعر الإجمالي المكتوب: قد تكون ضريبة أو خصمًا أو خطأ في القراءة */
  function sumBad(c) { var a = qOf(c.id)[0], s = 0, n = 0; if (!a || c.reply !== 'replied' || c.price === '' || c.price == null) return ''; (a.items || []).forEach(function (x) { if (x.p === '' || !cur.items[x.i]) return; n++; s += +x.p * qQty(cur.items[x.i].qty); }); if (!n || n < coItems(c).length || Math.abs(s - +c.price) <= Math.max(1, s * 0.005)) return '';
    return '<p class="rfqh-sumbad">' + esc(T('مجموع البنود %s لا يساوي السعر الإجمالي %t. راجع الضريبة أو الخصم.')).replace('%s', '<bdi dir="ltr">' + num(s) + '</bdi>').replace('%t', '<bdi dir="ltr">' + num(c.price) + '</bdi>') + '</p>'; }
  var ord = {}, ordFor = 0;
  function offers() {
    var r = cur, rs = r.results, low = null, curs = {}; rs.forEach(function (c) { if (c.reply === 'replied' && c.price !== '' && c.price != null) { curs[c.cur || 'SAR'] = 1; if (low == null || +c.price < low) low = +c.price; } }); if (Object.keys(curs).length > 1) low = null; /* عملات مختلفة: لا نقارن */
    var rep = rs.filter(function (c) { return c.reply === 'replied'; }).length;
    var pv = function (c) { return c.reply === 'replied' && c.price !== '' && c.price != null ? +c.price : null; }, one = Object.keys(curs).length === 1; /* الأقل سعرًا أولًا، ثم من لم يسعّر، ثم من اعتذر. الترتيب يثبت أثناء الكتابة حتى لا تتحرك الخانات */
    var rk = function (c) { return !c.ok ? 4 : c.reply === 'declined' ? 3 : pv(c) == null ? 2 : 1; };
    if (one && ordFor !== r.id) { ordFor = r.id; ord = {}; rs.slice().sort(function (a, b) { return rk(a) - rk(b) || (pv(a) || 0) - (pv(b) || 0); }).forEach(function (c, i) { ord[c.id] = i; }); }
    if (ordFor === r.id) rs = rs.slice().sort(function (a, b) { return ord[a.id] - ord[b.id]; });
    return '<div class="rfqh-card"><div class="rfqh-card-h"><h4>' + esc(T('مقارنة العروض')) + '</h4><small>' + esc(T('سجّل ردّ كل شركة وسعرها، ثم اختر العرض الفائز.')) + '</small><span class="rfqh-chip"><bdi dir="ltr">' + rep + ' / ' + rs.length + '</bdi> ' + esc(T('ردّت')) + '</span></div>'
      + '<div class="rfqh-offers">' + rs.map(function (c) {
        var isLow = c.reply === 'replied' && low != null && c.price !== '' && c.price != null && +c.price === low && rep > 1, pc = c.cur || 'SAR';
        return '<div class="rfqh-of' + (c.award ? ' won' : '') + (c.ok ? '' : ' off') + '" data-cid="' + c.id + '">'
          + '<div class="rfqh-of-n"><span class="rfqh-av">' + ini(c.name) + '</span><span class="min-w-0"><b>' + esc(c.name) + '</b>' + (c.ok ? '<small dir="ltr">' + esc((c.to || []).join(', ')) + '</small>' : '<small class="rfqh-err">' + esc(T('لم يُرسل')) + (c.error ? ': ' + esc(c.error) : '') + '</small>') + '</span>'
          + (c.award ? '<span class="rfqh-tag-won">🏆 ' + esc(T('الفائز')) + '</span>' : isLow ? '<span class="rfqh-tag-low">' + esc(T('أقل سعر')) + '</span>' : low > 0 && pv(c) > low ? '<span class="rfqh-tag-up"><bdi dir="ltr">+' + (Math.round((pv(c) - low) / low * 1000) / 10) + '%</bdi> ' + esc(T('عن الأقل')) + '</span>' : '') + '</div>'
          + (c.ok ? '<div class="rfqh-of-f"><div class="rfqh-rep" role="group" aria-label="' + esc(T('رد %s').replace('%s', c.name)) + '">' + [['', T('لم يردّ')], ['replied', T('ردّ بعرض')], ['declined', T('اعتذر')]].map(function (o) { return '<button type="button" data-rep="' + o[0] + '" aria-pressed="' + ((c.reply || '') === o[0]) + '"' + ((c.reply || '') === o[0] ? ' class="on"' : '') + '>' + esc(o[1]) + '</button>'; }).join('') + '</div>'
            + '<label class="rfqh-price"><input type="text" inputmode="decimal" dir="ltr" data-f="price" aria-label="' + esc(T('سعر %s').replace('%s', c.name)) + '" value="' + esc(c.price ? num(c.price) : '') + '" placeholder="' + esc(T('السعر')) + '"' + (c.reply === 'declined' ? ' disabled' : '') + '><select data-f="cur" aria-label="' + esc(T('عملة %s').replace('%s', c.name)) + '">' + CUR.map(function (x) { return '<option' + (x === pc ? ' selected' : '') + '>' + x + '</option>'; }).join('') + '</select></label>'
            + '<input type="text" class="rfqh-lead" data-f="lead" aria-label="' + esc(T('مدة توريد %s').replace('%s', c.name)) + '" dir="auto" value="' + esc(c.lead || '') + '" placeholder="' + esc(T('مدة التوريد')) + '"' + (c.reply === 'declined' ? ' disabled' : '') + '>'
            + '<button type="button" class="rfqh-award' + (c.award ? ' on' : '') + '" data-award="' + (c.award ? 0 : 1) + '"' + (c.reply === 'declined' ? ' disabled' : '') + '>' + esc(c.award ? T('إلغاء الترسية') : T('ترسية')) + '</button></div>' : '')
          + (c.ok ? sumBad(c) + qBlock(c) : '') + '</div>'; }).join('') + '</div></div>';
  }
  /* ---------- استقبال عروض الأسعار: ملف كل شركة، أسعار بنودها، والمقارنة ---------- */
  var edCid = null, guess = {};
  var qOf = function (cid) { return (cur.quotes || []).filter(function (x) { return x.cid === cid; }); };
  var qQty = function (v) { var m = String(v == null ? '' : v).replace(/[٠-٩]/g, function (ch) { return ch.charCodeAt(0) - 1632; }).match(/\d[\d,٬]*(?:\.\d+)?/), x = m ? parseFloat(m[0].replace(/[,٬]/g, '')) : 0; return x > 0 ? x : 1; }; /* أول رقم في نص الكمية فقط */
  /* السعر المكتوب بالصيغة الأمريكية أو الأوروبية: null إن كان فارغًا، وNaN إن كان سالبًا أو غير واضح (القواعد نفسها في vendors_price على الخادم) */
  var qCur = function (el) { var c = el && el.closest('[data-cid]'), s = c && c.querySelector('select[data-f=cur]'); return s ? s.value : ''; };
  var qNum = function (v, cu) { var d3 = /^(KWD|BHD|OMR|JOD|TND|IQD|LYD)$/.test(cu || ''); v = String(v == null ? '' : v).trim().replace(/[٠-٩]/g, function (ch) { return ch.charCodeAt(0) - 1632; }).replace(/[۰-۹]/g, function (ch) { return ch.charCodeAt(0) - 1776; }).replace(/[٬’]/g, "'").replace(/،/g, ','); if (!v) return null;
    var m = v.match(/^([^\d]*)(\d(?:[\d.,٫'\s]*\d)?)([^\d]*)$/), x; if (!m || /[-−–(]/.test(m[1])) return NaN; var n = m[2].replace(/\s+/g, "'");
    if (/^\d+$/.test(n) || (d3 && /^\d+\.\d{3}$/.test(n))) return +n;
    if ((x = n.match(/^(\d{1,3}(?:'\d{3})+|\d+)[.,٫](\d+)$|^(\d{1,3}(?:'\d{3})+)$/)) && !/^[1-9]\d{0,2}[.,]\d{3}$/.test(n)) return +((x[1] || x[3]).replace(/'/g, '') + '.' + (x[2] || 0));
    if ((x = n.match(/^\d{1,3}(?:,\d{3})+(?:[.٫](\d+))?$/))) return +(n.replace(/[.٫]\d+$/, '').replace(/,/g, '') + '.' + (x[1] || 0));
    if ((x = n.match(/^\d{1,3}(?:\.\d{3})+[,٫](\d+)$/)) || /^\d{1,3}(?:\.\d{3}){2,}$/.test(n)) return +(n.replace(/[,٫]\d+$/, '').replace(/\./g, '') + '.' + (x ? x[1] : 0));
    return NaN; };
  /* ما كُتب ولم يُحفظ بعد (أسعار البنود والأسعار والملاحظات) يبقى عند إعادة رسم الطلب */
  var kept = {};
  function fkey(x) { var c = x.closest('[data-cid]'), tr = x.closest('tr[data-i]'), a = ['data-qp', 'data-qn', 'data-qvalid'].filter(function (k) { return x.hasAttribute(k); })[0] || (x.dataset.f && x.tagName === 'INPUT' ? x.dataset.f : ''); return x.id === 'rfqh-note' ? cur.id + '::note' : c && a ? cur.id + ':' + c.dataset.cid + ':' + (a.indexOf('data-q') === 0 ? 'q:' : '') + a + (tr ? tr.dataset.i : '') : ''; }
  function forget(p) { Object.keys(kept).forEach(function (k) { if (k.indexOf(p) === 0) delete kept[k]; }); }
  function put() { body.querySelectorAll('input,textarea').forEach(function (x) { var k = fkey(x); if (k && kept[k] != null) x.value = kept[k]; }); }
  function coItems(c) { var idx = [], miss = false; (c.items || []).forEach(function (nm) { for (var i = 0; i < cur.items.length; i++) if (idx.indexOf(i) < 0 && String(cur.items[i].item).slice(0, 200) === nm) { idx.push(i); return; } miss = true; }); if (!idx.length || miss) idx = cur.items.map(function (_, i) { return i; }); return idx; }
  function qBlock(c) {
    var qs = qOf(c.id), act = qs[0], pr = act ? (act.items || []).filter(function (x) { return x.p !== ''; }).length : 0, pq = qs.filter(function (x) { return x.guess; })[0], g = guess[c.id] || (pq ? pq.guess : null);
    var mails = qs.filter(function (x) { return x.src === 'mail' && !x.has_file; }).map(function (x) { return '<details class="rfqh-qm"><summary>✉ ' + esc(T('رد بالبريد')) + ' · <bdi>' + esc(dt(x.at)) + '</bdi>' + (x.from ? ' · <bdi dir="ltr">' + esc(x.from) + '</bdi>' : '') + '</summary><p dir="auto">' + esc(x.body || T('الرد بلا نص.')) + '</p></details>'; }).join('');
    var files = qs.filter(function (x) { return x.has_file; }).map(function (x) { return '<span class="rfqh-qf"><a href="' + esc(x.dl) + '" title="' + esc(dt(x.at)) + (x.by ? ' · ' + esc(x.by) : '') + (x.from ? ' · ' + esc(x.from) : '') + '">' + (x.src === 'mail' ? '✉' : '📎') + ' <bdi>' + esc(x.file) + '</bdi></a>' + (V.edit && (canDel || x.uid === V.uid) ? '<button type="button" data-qdel="' + x.id + '" title="' + esc(T('حذف')) + '" aria-label="' + esc(T('حذف ملف %s').replace('%s', x.file)) + '">×</button>' : '') + '</span>'; }).join('');
    var h = '<div class="rfqh-qb">' + files + (V.edit ? '<label class="rfqh-qup" data-qupb role="button" tabindex="0" aria-label="' + esc(T('استلام عرض السعر') + ' ' + c.name) + '"><input type="file" data-qup hidden accept=".pdf,.xlsx,.xls,.csv,.docx,.doc,.txt,.png,.jpg,.jpeg,.webp,.eml,.msg">⬆ ' + esc(T('استلام عرض السعر')) + '</label>' : '')
      + (cur.items.length && (V.edit || pr) ? '<button type="button" class="rfqh-qed' + (edCid === c.id ? ' on' : '') + '" data-qed>' + esc(T('أسعار البنود')) + (pr ? ' <bdi dir="ltr">' + pr + '/' + coItems(c).length + '</bdi>' : '') + '</button>' : '')
      + (act && act.valid ? '<span class="rfqh-qv">' + esc(T('صلاحية العرض')) + ': <bdi>' + esc(act.valid) + '</bdi></span>' : '') + '</div>';
    h += mails;
    if (g) h += '<div class="rfqh-qg"><span>' + esc(pq && !guess[c.id] ? T('قرأنا من رد المورد') : T('قرأنا من الملف')) + ': ' + [g.total ? '<b><bdi dir="ltr">' + num(g.total) + (g.cur ? ' ' + esc(g.cur) : '') + '</bdi></b>' : '', g.lead ? esc(T('مدة التوريد')) + ' <bdi>' + esc(g.lead) + '</bdi>' : '', g.valid ? esc(T('صلاحية العرض')) + ' <bdi>' + esc(g.valid) + '</bdi>' : ''].filter(Boolean).join(' · ') + '</span><button type="button" data-qok>' + esc(T('اعتمد')) + '</button><button type="button" data-qno>' + esc(T('تجاهل')) + '</button></div>';
    return h + (edCid === c.id ? qEditor(c) : '');
  }
  function qEditor(c) { var act = qOf(c.id)[0] || {}, by = {}; (act.items || []).forEach(function (x) { by[x.i] = x; }); var ro = V.edit ? '' : ' disabled';
    var rows = coItems(c).map(function (i, n) { var it = cur.items[i], x = by[i] || {}; return '<tr data-i="' + i + '" data-q="' + esc(it.qty || '') + '"><td>' + (n + 1) + '</td><td>' + esc(it.item) + '</td><td>' + esc(it.qty || '-') + '</td><td><input type="text" inputmode="decimal" dir="ltr" class="rfqh-qi" data-qp value="' + esc(x.p != null && x.p !== '' ? num(x.p) : '') + '"' + ro + '></td><td><input type="text" dir="auto" class="rfqh-qi rfqh-qn" data-qn maxlength="200" value="' + esc(x.n || '') + '"' + ro + '></td><td data-qlt>-</td></tr>'; }).join('');
    return '<div class="rfqh-qe"><div class="rfqh-tw"><table class="rfq-tbl"><tr><th>#</th><th>' + esc(T('البند')) + '</th><th>' + esc(T('الكمية')) + '</th><th>' + esc(T('سعر الوحدة')) + ' (' + esc(c.cur || 'SAR') + ')</th><th>' + esc(T('ملاحظة')) + '</th><th>' + esc(T('الإجمالي')) + '</th></tr>' + rows + '</table></div>'
      + '<div class="rfqh-qe-f"><label>' + esc(T('صلاحية العرض')) + '<input type="text" dir="auto" class="rfqh-qi" data-qvalid maxlength="60" value="' + esc(act.valid || '') + '"' + ro + '></label><span class="rfqh-qsum">' + esc(T('إجمالي العرض')) + ': <b data-qsum>-</b></span>'
      + (V.edit ? '<button type="button" class="btn-ghost" data-qcancel>' + esc(T('إلغاء')) + '</button><button type="button" class="btn-primary" data-qsave>' + esc(T('حفظ الأسعار')) + '</button>' : '') + '</div></div>'; }
  function qCalc() { var bx = body.querySelector('.rfqh-qe'); if (!bx) return; var sum = 0, any = false; bx.querySelectorAll('tr[data-i]').forEach(function (tr) { var p = qNum(tr.querySelector('[data-qp]').value, qCur(bx)), q = qQty(tr.dataset.q); tr.querySelector('[data-qlt]').innerHTML = p == null || p !== p ? '-' : '<bdi dir="ltr">' + num(p * q) + '</bdi>'; tr.querySelector('[data-qp]').classList.toggle('bad', p !== p); if (p != null && p === p) { sum += p * q; any = true; } }); bx.querySelector('[data-qsum]').innerHTML = any ? '<bdi dir="ltr">' + num(sum) + '</bdi>' : '-'; }
  function panes() { return [].slice.call(body.querySelectorAll('.rfq-side,.rfq-main')); }
  function redraw() { var y = body.scrollTop, ys = panes().map(function (x) { return x.scrollTop; }), a = body.contains(document.activeElement) ? document.activeElement : null, k = a && fkey(a), c = a && a.closest('[data-cid]'), at = a && ['data-rep', 'data-award', 'data-qed', 'data-set', 'data-f'].filter(function (n) { return a.hasAttribute(n); })[0], sl = null; try { sl = k && [a.selectionStart, a.selectionEnd]; } catch (e) {}
    var av = at && a.getAttribute(at); drawOne(); body.scrollTop = y; panes().forEach(function (x, i) { x.scrollTop = ys[i] || 0; }); qCalc();
    var el = k ? [].filter.call(body.querySelectorAll('input,textarea'), function (x) { return fkey(x) === k; })[0] : at ? body.querySelector((c ? '[data-cid="' + c.dataset.cid + '"] ' : '') + '[' + at + (at === 'data-award' || at === 'data-qed' ? '' : '="' + av + '"') + ']') : null; /* المكان والتركيز كما كانا */
    if (el) { el.focus({ preventScroll: true }); if (sl) try { el.setSelectionRange(sl[0], sl[1]); } catch (e) {} } }
  function qApply(j) { if (j.quotes) cur.quotes = j.quotes; if (j.results && j.results.length) cur.results = j.results; if (j.status) cur.status = j.status; sync(); redraw(); }
  function qUpload(cid, file) { if (!file || !cur) return; if (V.maxUp && file.size > V.maxUp * 1048576) return toast(T('__big')); var fd = new FormData(); fd.append('_csrf', V.csrf); fd.append('action', 'rfq_q_up'); fd.append('id', cur.id); fd.append('cid', cid); fd.append('f', file); toast(T('يُرفع الملف…'));
    fetch(V.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': V.csrf, 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) { toast(j.error || T('تعذّر الحفظ')); return; }
      var g = j.guess || {}; if (g.total || g.lead || g.valid) guess[cid] = g; else delete guess[cid]; qApply(j); toast(j.read ? T('استُلم العرض') : T('استُلم العرض. لم نستطع قراءة نصه، فأدخل الأسعار يدويًّا.')); }).catch(function () { toast(T('تعذّر الحفظ')); }); }
  function qSave(cid, o) { var c = cur.results.filter(function (x) { return x.id === cid; })[0] || {}, act = qOf(cid)[0] || {}; o.action = 'rfq_q_save'; o.id = cur.id; o.cid = cid; if (o.cur == null) o.cur = c.cur || 'SAR'; if (o.lead == null) o.lead = c.lead || ''; if (o.valid == null) o.valid = act.valid || ''; if (o.items == null) o.items = JSON.stringify(act.items || []); if (o.total == null) o.total = c.price || '';
    return post(o).then(function (j) { if (!j.ok) { toast(j.error || T('تعذّر الحفظ')); return false; } delete guess[cid]; if (edCid === cid) edCid = null; forget(cur.id + ':' + cid + ':'); qApply(j); toast(T('حُفظ')); return true; }).catch(function () { toast(T('تعذّر الحفظ')); return false; }); }
  function matrix() {
    var r = cur, cols = r.results.filter(function (c) { var a = qOf(c.id)[0]; return a && (a.items || []).some(function (x) { return x.p !== ''; }); }); if (!cols.length) return '';
    var curs = {}; cols.forEach(function (c) { curs[c.cur || 'SAR'] = 1; }); var same = Object.keys(curs).length === 1;
    var maps = cols.map(function (c) { var m = {}; qOf(c.id)[0].items.forEach(function (x) { if (x.p !== '') m[x.i] = +x.p; }); return m; }), tots = cols.map(function () { return 0; });
    var rows = r.items.map(function (it, i) { var vals = maps.map(function (m) { return m[i]; }), have = vals.filter(function (v) { return v != null; }); if (!have.length) return ''; var mn = same && have.length > 1 ? Math.min.apply(null, have) : null, q = qQty(it.qty);
      return '<tr><td>' + (i + 1) + '</td><td>' + esc(it.item) + '</td><td>' + esc(it.qty || '-') + '</td>' + vals.map(function (v, k) { if (v == null) return '<td class="rfqh-mx-c">-</td>'; tots[k] += v * q; return '<td class="rfqh-mx-c' + (v === mn ? ' low' : '') + '"><bdi dir="ltr">' + num(v) + '</bdi></td>'; }).join('') + '</tr>'; }).join('');
    var cnt = maps.map(function (m) { return Object.keys(m).length; }), full = cnt.every(function (n) { return n === cnt[0]; }); /* لا نظلّل أقل إجمالي إن لم تسعّر الشركات البنود نفسها */
    var tmin = same && full && cols.length > 1 ? Math.min.apply(null, tots) : null;
    return '<div class="rfqh-card"><div class="rfqh-card-h"><h4>' + esc(T('مقارنة أسعار البنود')) + '</h4><small>' + esc(same ? T('أقل سعر لكل بند مظلَّل. الإجمالي = سعر الوحدة × الكمية.') : T('عملات العروض مختلفة، فلا نظلّل الأقل.')) + '</small></div><div class="rfqh-tw"><table class="rfq-tbl rfqh-mx"><tr><th>#</th><th>' + esc(T('البند')) + '</th><th>' + esc(T('الكمية')) + '</th>'
      + cols.map(function (c) { return '<th class="rfqh-mx-c"><bdi>' + esc(c.name) + '</bdi><small>' + esc(c.cur || 'SAR') + '</small></th>'; }).join('') + '</tr>' + rows
      + '<tr class="rfqh-mx-t"><td></td><td>' + esc(T('الإجمالي')) + '</td><td></td>' + tots.map(function (v) { return '<td class="rfqh-mx-c' + (v === tmin ? ' low' : '') + '"><bdi dir="ltr">' + num(v) + '</bdi></td>'; }).join('') + '</tr></table></div></div>';
  }
  function drawOne() {
    var r = cur; if (sub) sub.textContent = T('تفاصيل الطلب ومقارنة العروض');
    var flow = ['waiting', 'quoted', 'won'], fi = flow.indexOf(r.status);
    d.classList.add('rfqh-one'); var na = (r.results || []).length, nav = function (st, k, g) { return '<button type="button" data-step="' + st + '" title="' + esc(T(k)) + '" aria-label="' + esc(T(k)) + '">' + (RTL ? g[1] : g[0]) + '</button>'; };
    var h = '<div class="rfqh-bar"><button type="button" class="rfqh-bk" data-rfqh-back title="' + esc(T('كل الطلبات')) + '" aria-label="' + esc(T('كل الطلبات')) + '">' + (RTL ? '→' : '←') + '</button><div class="rfqh-hero"><div class="rfqh-hero-t"><h3 dir="auto">' + esc(r.title || r.file || T('طلب بدون عنوان')) + '</h3>' + pill(r.status) + '</div><p>' + [r.client ? '<bdi>' + esc(r.client) + '</bdi>' : '', '<bdi>' + esc(dt(r.at)) + '</bdi>', r.by ? '<span>' + esc(T('أرسله')) + ' <bdi>' + esc(r.by) + '</bdi></span>' : ''].filter(Boolean).join(' · ') + '</p></div>'
      + '<div class="rfqh-ba"><details class="rfqh-mn"><summary class="btn-ghost">' + esc(T('إجراءات')) + ' ' + ic('chevron-down', 'w-4 h-4') + '</summary><div class="rfqh-hero-a"><button type="button" class="btn-ghost" data-rfqh-link>' + esc(T('نسخ الرابط')) + '</button>' + (r.has_file ? '<a class="btn-ghost" href="' + esc(r.dl) + '">' + esc(T('الملف الأصلي')) + '</a>' : '') + '</div></details><span class="rfqh-nav">' + nav(-1, 'الطلب السابق', '‹›') + nav(1, 'الطلب التالي', '›‹') + '</span><button type="button" class="rfqh-bk" data-rfqh-x aria-label="' + esc(T('إغلاق')) + '">' + ic('x', 'w-5 h-5') + '</button></div></div>', ibx = '';
    var ib = r.inbox, hasRef = (r.results || []).some(function (x) { return x.ok && x.ref; });
    if (ib && r.status !== 'draft' && (r.results || []).some(function (x) { return x.ok; })) ibx = '<div class="rfqh-ib' + (ib.can && hasRef && !ib.err ? '' : ' warn') + '"><span>✉ ' + (!hasRef ? esc(T('أُرسل هذا الطلب قبل تفعيل سحب الردود، فارفع عروضه يدويًّا.')) : !ib.can ? esc(ib.why) : (esc(T('تُسحب ردود الموردين تلقائيًّا كل ساعة من')) + ' <bdi dir="ltr">' + esc(ib.box) + '</bdi>' + (ib.err ? ' · ' + esc(ib.err) : ib.at ? ' · ' + esc(T('آخر فحص')) + ' <bdi>' + esc(new Date(ib.at * 1000).toLocaleString(document.documentElement.lang || 'ar', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })) + '</bdi>' : ''))) + '</span>' + (ib.can && hasRef && V.edit ? '<button type="button" class="btn-ghost" data-rfqh-inbox>' + esc(T('افحص البريد الآن')) + '</button>' : '') + '</div>';
    h += '<div class="rfqh-flow">' + flow.map(function (s2, i) { return '<button type="button" data-set="' + s2 + '"' + (r.status === s2 ? ' aria-current="step"' : '') + ' class="' + (r.status === s2 ? 'on' : fi > i ? 'ok' : '') + '"><span>' + (fi > i ? '✓' : i + 1) + '</span>' + esc(ST[s2]) + '</button>'; }).join('<i></i>')
      + '<span class="rfqh-flow-x"><button type="button" data-set="lost"' + (r.status === 'lost' ? ' aria-current="step" class="on lost"' : '') + '>' + esc(ST.lost) + '</button><button type="button" data-set="closed"' + (r.status === 'closed' ? ' aria-current="step" class="on"' : '') + '>' + esc(ST.closed) + '</button></span></div>';
    var rep = r.results.filter(function (c) { return c.reply === 'replied'; }).length, x = dl(r.deadline);
    var day = x && x.date ? '<b>' + esc(x.date.toLocaleDateString(lang, { day: 'numeric', month: 'short' })) + '</b>' : '<b dir="auto">' + esc(r.deadline || '-') + '</b>', left = x && x.date && isOpen(r.status) ? '<small class="' + (x.days < 0 ? 'x' : x.days <= 3 ? 'w' : '') + '">' + esc(x.days < 0 ? T('فات الموعد') : x.days === 0 ? T('اليوم') : (EN ? x.days + ' days left' : 'باقي ' + x.days + ' يوم')) + '</small>' : '';
    var strip = '<div class="rfqh-strip"><div><span>' + esc(T('البنود')) + '</span><b>' + r.items.length + '</b></div><div><span>' + esc(T('أُرسل')) + '</span><b><bdi dir="ltr">' + r.sent + ' / ' + r.total + '</bdi></b></div><div><span>' + esc(T('ردّت')) + '</span><b><bdi dir="ltr">' + rep + ' / ' + r.sent + '</bdi></b><i class="rfqh-prog"><i style="width:' + (r.sent ? Math.round(100 * rep / r.sent) : 0) + '%"></i></i></div><div><span>' + esc(T('آخر موعد')) + '</span>' + day + left + '</div></div>';
    var side = '<div class="rfqh-card rfqh-meta"><h4 class="rfqh-h">' + esc(T('تفاصيل الطلب')) + '</h4>'
      + (r.client ? '<div><span>' + esc(T('العميل')) + '</span><b dir="auto">' + esc(r.client) + '</b></div>' : '')
      + '<div><span>' + esc(T('المرسل')) + '</span><b>' + esc(r.sender === 'personal' ? T('إيميلي الشخصي') : T('إيميل الشركة')) + '</b></div>'
      + (r.file ? '<div><span>' + esc(T('الملف')) + '</span><b dir="auto" class="rfqh-fn">' + esc(r.file) + '</b></div>' : '') + '</div>'
      + '<div class="rfqh-card"><h4 class="rfqh-h">' + esc(T('ملاحظات')) + ' <small id="rfqh-saved" hidden>✓ ' + esc(T('حُفظ')) + '</small></h4><textarea id="rfqh-note" class="rfqh-note" rows="4" placeholder="' + esc(T('اكتب ملاحظاتك عن العروض والأسعار…')) + '" dir="auto">' + esc(r.note) + '</textarea></div>'
      + (canDel ? '<button type="button" class="rfqh-del" data-rfqh-del>🗑 ' + esc(T('حذف الطلب')) + '</button>' : '');
    var main = offers() + matrix();
    var itp = '<div class="rfqh-card"><table class="rfqh-it"><tr><th>#</th><th>' + esc(T('البند')) + '</th><th>' + esc(T('الكمية')) + '</th></tr>' + r.items.map(function (it, i) { return '<tr><td>' + (i + 1) + '</td><td data-rq-it="' + i + '"><b><bdi>' + esc(it.item) + '</bdi></b>' + (it.spec ? '<p dir="auto">' + esc(it.spec) + '</p>' : '') + '</td><td>' + (it.qty ? '<span class="rfqh-qt" dir="auto">' + esc(it.qty) + '</span>' : '-') + '</td></tr>'; }).join('') + '</table></div>';
    var mlp = '<div class="rfqh-card">' + r.results.map(function (c) {
      return '<details class="rfqh-mail"><summary><span class="rfqh-av">' + ini(c.name) + '</span><span class="rfqh-ml"><b><bdi>' + esc(c.name) + '</bdi></b><small><bdi dir="ltr">' + esc((c.to || []).join(', ')) + '</bdi></small></span>' + (c.ok ? '<span class="rfq-tag rfq-tag-v">' + esc(T('أُرسل')) + '</span>' : '<span class="rfq-tag rfq-tag-x">' + esc(T('لم يُرسل')) + '</span>') + ic('chevron-down', 'w-4 h-4') + '</summary><div>'
        + (c.subject ? '<p>✉ <span dir="auto">' + esc(c.subject) + '</span></p>' : '') + (c.items && c.items.length ? '<span class="rfqh-cos">' + c.items.map(function (x2) { return '<i>' + esc(x2) + '</i>'; }).join('') + '</span>' : '')
        + (c.att_names && c.att_names.length ? '<p>📎 ' + esc(c.att_names.join(' · ')) + '</p>' : '') + (!c.ok && c.error ? '<p class="rfqh-err">' + esc(c.error) + '</p>' : '') + '</div></details>'; }).join('') + '</div>';
    var act = '<details class="rfqh-card vd-act" data-rfqh-act><summary>' + esc((V.L || {}).actT) + '</summary><div></div></details>';
    if (tabOf !== r.id) { tabOf = r.id; tabK = 'of'; } var tb = [['of', T('العروض'), na, main], ['it', T('البنود'), r.items.length, itp], ['ml', T('الرسائل المرسلة'), na, mlp], ['ac', (V.L || {}).actT, 0, act]];
    mv(r.id); body.innerHTML = h + '<div class="rfq-2 rfqh-2d"><aside class="rfq-side"><div class="rfqh-a2 rfqh-col" id="rfqh-side">' + side + '</div></aside><div class="rfq-main">' + strip + ibx + '<div class="rfqh-tabs" role="tablist" aria-label="' + esc(T('تفاصيل الطلب')) + '">' + tb.map(function (t) { return '<button type="button" role="tab" id="rfqh-tb-' + t[0] + '" data-rt="' + t[0] + '" aria-controls="rfqh-pn-' + t[0] + '">' + esc(t[1]) + (t[2] ? ' <b>' + t[2] + '</b>' : '') + '</button>'; }).join('') + '</div>'
      + tb.map(function (t) { return '<div role="tabpanel" data-rp="' + t[0] + '" id="rfqh-pn-' + t[0] + '" aria-labelledby="rfqh-tb-' + t[0] + '">' + (t[0] === 'of' ? '<div class="rfqh-col" id="rfqh-main">' + t[3] + '</div>' : t[3]) + '</div>'; }).join('') + '</div></div>'; body.scrollTop = 0; rtab(tabK);
    put(); if (kept[r.id + '::note'] != null && noteBad === r.id) noteState('bad'); if (window.vdRq) vdRq.one(r, HX); }
  var tabOf = 0, tabK = 'of', ic = function (n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; };
  function rtab(k, f) { tabK = k; body.querySelectorAll('[data-rt]').forEach(function (b) { var on = b.dataset.rt === k; b.setAttribute('aria-selected', on ? 'true' : 'false'); b.tabIndex = on ? 0 : -1; if (on && f) b.focus(); }); body.querySelectorAll('[data-rp]').forEach(function (x) { x.hidden = x.dataset.rp !== k; }); if (k === 'ac') { var a = body.querySelector('[data-rfqh-act]'); if (a) a.open = true; } }
  body.addEventListener('click', function (e) { var b = e.target.closest('[data-rt]'); if (b) return rtab(b.dataset.rt); if (e.target.closest('[data-rfqh-x]')) return d.close(); var m = body.querySelector('.rfqh-mn[open]'); if (m && (!m.contains(e.target) || e.target.closest('.rfqh-hero-a>*'))) m.open = false; });
  body.addEventListener('keydown', function (e) { var b = e.target.closest('[data-rt]'), m = e.target.closest('.rfqh-mn[open]'); if (m && e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); m.open = false; m.firstChild.focus(); return; } if (!b) return; var l = [].slice.call(body.querySelectorAll('[data-rt]')), st = { ArrowLeft: RTL ? 1 : -1, ArrowRight: RTL ? -1 : 1 }[e.key]; if (!st) return; e.preventDefault(); rtab(l[(l.indexOf(b) + st + l.length) % l.length].dataset.rt, true); });
  /* الملاحظات: تُحفظ تلقائيًّا بالدور، وعند تعذّر الحفظ يبقى النص مع زر إعادة المحاولة */
  var noteT = null, noteBad = 0, noteQ = Promise.resolve();
  function noteState(s) { var x = document.getElementById('rfqh-saved'); if (!x) return; x.hidden = !s; x.className = s === 'bad' ? 'rfqh-err' : ''; x.innerHTML = s === 'bad' ? esc(T('لم يُحفظ')) + ' · <button type="button" class="link" data-note-again>' + esc(T('أعد المحاولة')) + '</button>' : '✓ ' + esc(T('حُفظ')); if (s === 'ok') setTimeout(function () { if (!x.className) x.hidden = true; }, 1500); }
  function noteSave(r) { clearTimeout(noteT); var k = r.id + '::note', v = kept[k]; if (v == null) return; noteQ = noteQ.then(function () { return post({ action: 'rfq_upd', id: r.id, note: v }); }).then(function (j) { var on = cur && cur.id === r.id;
    if (!j.ok) { noteBad = r.id; if (on) noteState('bad'); else toast(T('تعذّر الحفظ')); return; } noteBad = 0; r.note = v; if (kept[k] === v) delete kept[k]; if (on) noteState('ok'); });
  }
  function setStatus(v) { if (!cur || cur.status === v) return; var r = cur, won = r.results.some(function (c) { return c.award; });
    if (v === 'won' && !won) { var bs = body.querySelectorAll('[data-award]:not([disabled])'); toast(T('اختر الشركة الفائزة أولًا بزر «ترسية» في بطاقتها، فتتغيّر الحالة تلقائيًّا.'), 4500); bs.forEach(function (b) { b.classList.add('ask'); setTimeout(function () { b.classList.remove('ask'); }, 4500); }); if (bs[0]) { bs[0].scrollIntoView({ block: 'center', behavior: 'smooth' }); bs[0].focus({ preventScroll: true }); } return; }
    (won && ['won', 'closed'].indexOf(v) < 0 ? vdAsk(T('تغيير الحالة يلغي اختيار الشركة الفائزة. هل تتابع؟'), { ok: T('متابعة') }) : Promise.resolve(true)).then(function (ok) { if (!ok || cur !== r) return; var old = r.status; r.status = v; sync(); redraw();
      post({ action: 'rfq_upd', id: r.id, status: v }).then(function (j) { if (!j.ok) { r.status = old; toast(j.error || T('تعذّر الحفظ')); } else { if (j.results) r.results = j.results; r.status = j.status || v; toast(T('حُفظت الحالة')); } if (cur === r) { sync(); redraw(); } }); }); }
  function co(cid, o, full) { var r = cur, k = r.id + ':' + cid + ':', f = o.price != null ? 'price' : o.lead != null ? 'lead' : ''; o.action = 'rfq_co'; o.id = r.id; o.cid = cid;
    return post(o).then(function (j) { if (!j.ok) { toast(j.error || T('تعذّر الحفظ'), 3500); if (cur === r && f) ferr(cid, f, j.error || T('لم يُحفظ')); return; } if (f && kept[k + f] === o[f]) delete kept[k + f]; if (o.reply != null || o.award != null) forget(k + 'price'); r.results = j.results; r.status = j.status; if (cur !== r) return; sync(); if (full) redraw(); else { var s2 = body.querySelector('.rfqh-hero .rfqh-st'); if (s2) s2.outerHTML = pill(cur.status); ferr(cid, f, ''); } toast(T('حُفظ')); }); }
  function ferr(cid, f, m) { var x = body.querySelector('[data-cid="' + cid + '"] [data-f="' + f + '"]'); if (!x) return; var bx = x.closest('.rfqh-of-f'), e = bx.querySelector('.rfqh-ferr'); x.setAttribute('aria-invalid', m ? 'true' : 'false'); if (!m) { if (e) e.remove(); return; } if (!e) { e = document.createElement('small'); e.className = 'rfqh-err rfqh-ferr'; bx.appendChild(e); } e.textContent = m; }
  body.addEventListener('change', function (e) { if (e.target.hasAttribute && e.target.hasAttribute('data-qup')) { var qc = e.target.closest('[data-cid]'); if (qc && e.target.files[0]) qUpload(+qc.dataset.cid, e.target.files[0]); e.target.value = ''; } });
  body.addEventListener('input', function (e) { if (!cur || !e.target.closest) return; var k = fkey(e.target); if (k) kept[k] = e.target.value; if (e.target.id === 'rfqh-note') { var r = cur; clearTimeout(noteT); noteT = setTimeout(function () { noteSave(r); }, 700); } if (e.target.closest('.rfqh-qe')) qCalc(); });
  body.addEventListener('focusout', function (e) { if (cur && e.target.id === 'rfqh-note' && noteBad !== cur.id) noteSave(cur); });
  body.addEventListener('dragover', function (e) { var c = V.edit && cur && e.target.closest && e.target.closest('.rfqh-of[data-cid]:not(.off)'); if (!c) return; e.preventDefault(); c.classList.add('drop'); });
  body.addEventListener('dragleave', function (e) { var c = e.target.closest && e.target.closest('.rfqh-of.drop'); if (c && !c.contains(e.relatedTarget)) c.classList.remove('drop'); });
  body.addEventListener('drop', function (e) { var c = V.edit && cur && e.target.closest && e.target.closest('.rfqh-of[data-cid]:not(.off)'); if (!c) return; e.preventDefault(); c.classList.remove('drop'); if (e.dataTransfer.files[0]) qUpload(+c.dataset.cid, e.dataTransfer.files[0]); });
  body.addEventListener('change', function (e) { var f = e.target.dataset.f, of = e.target.closest('[data-cid]'); if (!f || !of || !cur) return; var o = {}; o[f] = e.target.value; if (f === 'price') o.cur = qCur(of); co(+of.dataset.cid, o, f === 'price' || f === 'cur'); });
  body.addEventListener('click', function (e) {
    var t = e.target.closest('[data-ddel],[data-rid],[data-rfqh-link],[data-fs],[data-rfqh-back],[data-rfqh-del],[data-rfqh-retry],[data-rfqh-more],[data-rfqh-again],[data-rfqh-csv],[data-rfqh-clear],[data-rfqh-new],[data-set],[data-rep],[data-award],[data-step],[data-qdel],[data-qed],[data-qsave],[data-qcancel],[data-qok],[data-qno],[data-rfqh-inbox],[data-note-again]'); if (!t || t.disabled) return;
    if (t.dataset.ddel) { var di = t.dataset.ddel; return vdAsk(T('هل تحذف هذه المسودة؟ يمكنك استعادتها من «المحذوفات».'), { ok: T('احذف'), danger: true }).then(function (ok) { if (!ok) return; post({ action: 'rfq_del', id: di }).then(function (j) { if (!j.ok) return toast(j.error || T('تعذّر الاتصال، أعد المحاولة.')); list = list.filter(function (x) { return String(x.id) !== String(di); }); load(); undo(j, T('حُذفت المسودة.')); }); }); }
    if (t.dataset.draft && window.vdRfqResume) { d.close(); return window.vdRfqResume(+t.dataset.rid); }
    if (t.dataset.rid) return open1(t.dataset.rid);
    if (t.hasAttribute('data-fs')) { fs = t.dataset.fs; body.querySelectorAll('[data-fs]').forEach(function (x) { x.classList.toggle('on', x === t); x.setAttribute('aria-pressed', String(x === t)); }); return find(); }
    if (t.hasAttribute('data-rfqh-more')) return more();
    if (t.hasAttribute('data-rfqh-again')) return find();
    if (t.hasAttribute('data-rfqh-link')) return vdCopy(location.origin + location.pathname + (/[?&]p=/.test(location.search) ? '?p=vendors' : '') + '#r=' + cur.id);
    if (t.hasAttribute('data-rfqh-back')) vdUrl('r', 0);
    if (t.hasAttribute('data-rfqh-back')) return stale ? load() : drawList();
    if (t.hasAttribute('data-rfqh-retry')) return load();
    if (t.hasAttribute('data-rfqh-csv')) return csv();
    if (t.hasAttribute('data-rfqh-clear')) { q = ''; fs = ''; return load(); }
    if (t.hasAttribute('data-rfqh-new')) { d.close(); var rb = document.getElementById('vd-rfq-btn'); if (rb) rb.click(); return; }
    if (t.dataset.set) return setStatus(t.dataset.set);
    if (t.dataset.step) { var i = list.findIndex(function (x) { return x.id === cur.id; }), n = i < 0 ? null : list[i + +t.dataset.step]; if (n) open1(n.id); return; }
    var of = t.closest('[data-cid]');
    if (t.dataset.qdel) { var qd = t.dataset.qdel; return vdAsk(T('هل تحذف ملف العرض هذا؟'), { ok: T('احذف'), danger: true }).then(function (ok) { if (!ok) return; post({ action: 'rfq_q_del', qid: qd }).then(function (j) { if (!j.ok) return toast(j.error || T('تعذّر الحفظ'), 3500); qApply(j); toast(T('حُذف الملف')); }); }); }
    if (t.hasAttribute('data-qed') && of) { edCid = edCid === +of.dataset.cid ? null : +of.dataset.cid; return redraw(); }
    if (t.hasAttribute('data-note-again')) return noteSave(cur);
    if (t.hasAttribute('data-qcancel')) { forget(cur.id + ':' + edCid + ':q:'); edCid = null; return redraw(); }
    if (t.hasAttribute('data-qno') && of) { var cq = +of.dataset.cid; delete guess[cq]; cur.quotes.forEach(function (x) { if (x.cid === cq) x.guess = null; }); post({ action: 'rfq_q_gclr', id: cur.id, cid: cq }); return redraw(); }
    if (t.hasAttribute('data-rfqh-inbox')) { t.disabled = true; toast(T('يُفحص البريد…')); return post({ action: 'rfq_inbox', id: cur.id }).then(function (j) { if (!j.ok) throw 0; cur.inbox = j.inbox; qApply(j); toast(j.inbox && j.inbox.err ? j.inbox.err : (j.added ? T('وصلت ردود جديدة') + ': ' + j.added : T('لا ردود جديدة في البريد'))); }).catch(function () { t.disabled = false; toast(T('تعذّر فحص البريد')); }); }
    if (t.hasAttribute('data-qok') && of) { var g0 = guess[+of.dataset.cid] || ((qOf(+of.dataset.cid).filter(function (x) { return x.guess; })[0] || {}).guess) || {}, o0 = {}; if (g0.total) { o0.total = g0.total; if (g0.cur) o0.cur = g0.cur; } if (g0.lead) o0.lead = g0.lead; if (g0.valid) o0.valid = g0.valid; return qSave(+of.dataset.cid, o0); }
    if (t.hasAttribute('data-qsave') && of) { var bx = of.querySelector('.rfqh-qe'), ln = []; var wr = null; bx.querySelectorAll('tr[data-i]').forEach(function (tr) { var pv = qNum(tr.querySelector('[data-qp]').value, qCur(of)), nv = tr.querySelector('[data-qn]').value.trim(); if (pv !== pv && !wr) wr = tr.querySelector('[data-qp]'); if (pv != null || nv) ln.push({ i: +tr.dataset.i, p: pv == null ? '' : String(pv), n: nv }); }); if (wr) { toast(T('سعر غير واضح. اكتبه مثل 1234.50'), 3500); wr.focus(); return; } t.disabled = true; return qSave(+of.dataset.cid, { items: JSON.stringify(ln), valid: bx.querySelector('[data-qvalid]').value.trim() }).then(function (ok) { if (!ok) t.disabled = false; }); }
    if (t.hasAttribute('data-rep') && of) { var rc = +of.dataset.cid, rp = t.dataset.rep, wn = cur.results.some(function (x) { return x.id === rc && x.award; }); return (wn && rp !== 'replied' ? vdAsk(T('هذه الشركة هي الفائزة. تغيير ردّها يلغي الترسية. هل تتابع؟'), { ok: T('متابعة') }) : Promise.resolve(true)).then(function (ok) { if (ok && cur) co(rc, { reply: rp }, true); }); }
    if (t.dataset.award === '1' && of && window.vdRq && vdRq.lock()) return vdRq.win(+of.dataset.cid);
    if (t.hasAttribute('data-award') && of) return co(+of.dataset.cid, { award: t.dataset.award }, true);
    if (t.hasAttribute('data-rfqh-del')) { if (!cur) return; var c0 = cur; vdAsk(T('هل تحذف هذا الطلب؟ يمكنك استعادته من «المحذوفات».'), { danger: true }).then(function (ok) { if (!ok) return; t.disabled = true;
      post({ action: 'rfq_del', id: c0.id }).then(function (j) { if (!j.ok) { t.disabled = false; toast(j.error || T('تعذّر الاتصال، أعد المحاولة.')); return; } list = list.filter(function (x) { return x.id !== c0.id; }); load(); undo(j, T('حُذف الطلب')); }); }); }
  });
  d.addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches && e.target.matches('[data-qupb]')) { e.preventDefault(); e.target.click(); return; } if (!cur || /INPUT|TEXTAREA|SELECT/.test(e.target.tagName)) return; if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { var st = (e.key === 'ArrowLeft') === RTL ? 1 : -1, nb = body.querySelector('[data-step="' + st + '"]'); if (nb) nb.click(); } });
  // Escape في تفاصيل طلب يعود إلى القائمة أولًا، والثاني يغلق النافذة
  d.addEventListener('cancel', function (e) { if (e.target !== d || !cur) return; e.preventDefault(); if (body.contains(document.activeElement)) document.activeElement.blur(); var bk = body.querySelector('[data-rfqh-back]'); if (bk) bk.click(); else drawList(); });
  function undo(j, m) { if (window.vdUndo && window.fxToast && j.trash) vdUndo(j.trash, m, function () { load(); }); else toast(m); }
  function show(id) { if (!d.open) d.showModal(); load(id ? function () { open1(id); } : null); }
  body.addEventListener('toggle', function (e) { if (e.target.matches('[data-rfqh-act]') && e.target.open && cur) vdActs(e.target.lastElementChild, 'r', cur.id); }, true);
  window.vdRfqShow = show; if (/^#r=\d+$/.test(location.hash)) { var hr = +location.hash.slice(3); setTimeout(function () { show(hr); }, 0); }
  d.addEventListener('close', function () { vdUrl('r', 0); });
  window.addEventListener('popstate', function () { if (!d.isConnected) return; var m = location.hash.match(/^#r=(\d+)$/); if (m) { if (!d.open) show(+m[1]); else if (!cur || cur.id !== +m[1]) open1(+m[1]); return; } if (!d.open) return; if (cur) { if (stale) load(); else drawList(); } else d.close(); });
  b.addEventListener('click', function () { show(); });
  /* من عمود «التسعير» في قائمة الشركات: يفتح السجل مصفّى باسم الشركة */
  document.addEventListener('click', function (e) { var x = e.target.closest('[data-rfqv]'); if (!x) return; e.preventDefault(); e.stopPropagation(); q = x.dataset.rfqv; fs = ''; show(); }, true);
  d.querySelectorAll('[data-rfqh-close]').forEach(function (x) { x.addEventListener('click', function () { d.close(); }); });
  document.addEventListener('click', function (e) { var t = e.target.closest('[data-rfqh-open]'); if (!t) return; var rq = document.getElementById('vd-rfq'); if (rq && rq.open) rq.close(); show(t.dataset.rfqhOpen); });
})();

/* Excel: تصدير الشركات وأشخاصها في ملف واحد، واستيراد الملف بعد معاينة كل تغيير قبل حفظه */
(function () {
  var V = window.VD || {}, X = V.X || {}, d = document.getElementById('vd-xl'), btn = document.getElementById('vd-xl-btn'); if (!d || !btn) return;
  var A = document.getElementById('xl-a'), B = document.getElementById('xl-b'), steps = document.getElementById('xl-steps'), drop = document.getElementById('xl-drop'), inp = document.getElementById('xl-file'),
    back = document.getElementById('xl-back'), go = document.getElementById('xl-go'), cancel = document.getElementById('xl-cancel');
  var file = null, data = null, busy = false, saved = false, st = { tab: 'c', op: '', q: '' };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-4 h-4') : ''; }
  function f1(s, a) { return String(s).replace('%s', a); }
  function step(n) { [].forEach.call(steps.children, function (li, i) { li.className = i < n ? 'ok' : (i === n ? 'on' : ''); }); d.classList.toggle('xl-s2', n > 0); }
  function err(m) { var o = A.querySelector('.rfq-err'); if (o) o.remove(); if (!m) return; var e = document.createElement('div'); e.className = 'rfq-err'; e.setAttribute('role', 'alert'); e.textContent = m; A.insertBefore(e, A.firstChild); A.scrollTop = 0; }
  function home(m) { busy = false; data = null; file = null; inp.value = ''; A.hidden = false; B.hidden = true; B.innerHTML = ''; back.hidden = true; go.hidden = true; cancel.hidden = false; step(0); err(m || ''); }
  function load(msg) { err(''); A.hidden = true; B.hidden = false; back.hidden = true; go.hidden = true; B.innerHTML = '<div class="rfq-load"><span class="rfq-spin"></span><b>' + esc(msg) + '</b><small dir="ltr">' + esc(file ? file.name : '') + '</small></div>'; }
  function send(action, extra) {
    var fd = new FormData(); fd.append('_csrf', V.csrf); fd.append('action', action); fd.append('file', file); Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
    return fetch(V.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': V.csrf } }).then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { throw new Error(r.status === 413 ? f1(X.big, X.max) : ((V.L && V.L.err) || 'Error')); } }); });
  }
  function firstTab(j) { var s = j.sum; return (s.c.new + s.c.upd) ? 'c' : ((s.p.new + s.p.upd) ? 'p' : (s.l.new ? 'l' : (s.rej ? 'r' : 'c'))); }
  function pick(f) {
    if (!f || busy) return;
    if (!/\.xlsx$/i.test(f.name)) return err(X.only);
    if (f.size > X.max * 1048576) return err(f1(X.big, X.max));
    file = f; busy = true; step(1); load(X.reading);
    send('xl_preview').then(function (j) { busy = false; if (!j || !j.ok) return home((j && j.error) || (V.L && V.L.err)); data = j; st = { tab: firstTab(j), op: '', q: '' }; draw(''); }).catch(function (e) { home(e.message); });
  }
  function parts(a) { return a.filter(function (x) { return x[0] > 0; }).map(function (x) { return x[1] + ' ' + x[0]; }).join(' · '); }
  function kpi(k, n, lab, sub, click) { return '<' + (click && n ? 'button type="button" data-kpi="' + k + '"' : 'div') + ' class="xl-kpi is-' + k + (n ? '' : ' is-zero') + '"><b>' + n + '</b><span>' + esc(lab) + '</span>' + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</' + (click && n ? 'button' : 'div') + '>'; }
  function draw(flash) {
    var j = data, s = j.sum, nw = s.c.new + s.p.new + s.l.new, up = s.c.upd + s.p.upd, same = s.c.same + s.p.same + s.l.same, h = '';
    if (flash) h += '<div class="rfq-err xl-flash" role="alert">' + esc(flash) + '</div>';
    h += '<div class="xl-kpis">' + kpi('new', nw, X.kNew, parts([[s.c.new, X.u.c], [s.p.new, X.u.p], [s.l.new, X.u.l]]), true) + kpi('upd', up, X.kUpd, parts([[s.c.upd, X.u.c], [s.p.upd, X.u.p]]), true) + kpi('same', same, X.kSame, '', false) + kpi('rej', s.rej, X.kRej, '', true) + '</div>';
    if (!j.total) h += '<div class="xl-empty">' + ic(s.rej ? 'alert' : 'check', 'w-7 h-7') + '<b>' + esc(s.rej ? X.noneRej : X.none) + '</b></div>';
    if (j.total || s.rej) {
      h += '<div class="xl-bar"><nav class="xl-tabs" role="tablist">' + ['c', 'p', 'l', 'r'].map(function (k) { var n = k === 'r' ? s.rej : (s[k].new + (s[k].upd || 0)); return '<button type="button" role="tab" id="xl-tb-' + k + '" aria-controls="xl-list" data-tab="' + k + '"' + (n ? '' : ' disabled') + '>' + esc(X.tabs[k]) + '<i>' + n + '</i></button>'; }).join('') + '</nav>'
        + '<label class="xl-q">' + ic('search', 'w-4 h-4') + '<input type="search" id="xl-q" placeholder="' + esc(X.q) + '" autocomplete="off"></label></div><div class="xl-list" id="xl-list" role="tabpanel"></div>';
    }
    h += '<p class="xl-keep">' + ic('lock', 'w-4 h-4') + '<span>' + esc(X.keep) + '</span></p>';
    B.innerHTML = h; A.hidden = true; B.hidden = false; back.hidden = false; cancel.hidden = false; go.hidden = !j.total; go.disabled = false; go.textContent = f1(X.go, j.total); list();
  }
  function val(v) { return v === '' || v == null ? '<em>' + esc(X.empty) + '</em>' : esc(v); }
  function changes(ch) {
    return '<dl class="xl-ch">' + ch.map(function (c) {
      if (c.add || c.del) return '<div><dt>' + esc(c.f) + '</dt><dd>' + (c.add || []).map(function (x) { return '<span class="xl-add"><bdi>' + esc(x) + '</bdi></span>'; }).join('') + (c.del || []).map(function (x) { return '<span class="xl-del"><bdi>' + esc(x) + '</bdi></span>'; }).join('') + '</dd></div>';
      return '<div><dt>' + esc(c.f) + '</dt><dd><del dir="auto">' + val(c.a) + '</del><span class="xl-ar" aria-hidden="true"></span><ins dir="auto">' + val(c.b) + '</ins></dd></div>';
    }).join('') + '</dl>';
  }
  function item(k, x) {
    if (k === 'r') return '<article class="xl-it is-rej"><header><span class="xl-bd">' + esc(x.sheet) + '</span><b dir="auto">' + esc(x.name || '-') + '</b><i>' + esc(f1(X.row, x.row)) + '</i></header><p class="xl-why">' + ic('alert', 'w-4 h-4') + '<span>' + esc(x.why) + '</span></p></article>';
    var h = '<article class="xl-it is-' + x.op + '"><header><span class="xl-bd">' + esc(x.op === 'new' ? X.bNew : X.bUpd) + '</span>';
    if (k === 'l') h += '<span class="xl-lk"><small>' + esc(X.vend) + '</small><b dir="auto">' + esc(x.name) + '</b></span><span class="xl-ar" aria-hidden="true"></span><span class="xl-lk"><small>' + esc(X.dist) + '</small><b dir="auto">' + esc(x.sub) + '</b></span>';
    else h += '<b dir="auto">' + esc(x.name) + '</b>' + (x.sub ? '<small dir="auto">' + esc(x.sub) + '</small>' : '');
    h += '<i>' + esc(f1(X.row, x.row)) + '</i></header>';
    if (x.facts && x.facts.length) h += '<p class="xl-facts">' + x.facts.map(function (f) { return '<span dir="auto">' + esc(f) + '</span>'; }).join('') + '</p>';
    if (x.ch && x.ch.length) h += changes(x.ch);
    if (x.note) h += '<p class="xl-nt">' + esc(x.note) + '</p>';
    return h + '</article>';
  }
  function text(k, x) { return (k === 'r' ? [x.sheet, x.name, x.why] : [x.name, x.sub, x.note || ''].concat(x.facts || []).concat((x.ch || []).map(function (c) { return [c.f, c.a || '', c.b || ''].concat(c.add || []).concat(c.del || []).join(' '); }))).join(' ').toLowerCase(); }
  function list() {
    var box = document.getElementById('xl-list'); if (!box) return;
    var j = data, k = st.tab, src = k === 'r' ? j.rej : (j.items[k] || []), q = st.q.trim().toLowerCase();
    var rows = src.filter(function (x) { return (k === 'r' || !st.op || x.op === st.op) && (!q || text(k, x).indexOf(q) >= 0); });
    [].forEach.call(B.querySelectorAll('[data-tab]'), function (b) { var on = b.dataset.tab === k; b.classList.toggle('on', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
    [].forEach.call(B.querySelectorAll('[data-kpi]'), function (b) { b.classList.toggle('on', (b.dataset.kpi === 'rej' && k === 'r') || (k !== 'r' && b.dataset.kpi === st.op)); });
    var h = k === 'r' && src.length ? '<p class="xl-hint">' + esc(X.rejHint + (j.total ? ' ' + X.rejRest : '')) + '</p>' : '';
    h += rows.map(function (x) { return item(k, x); }).join('');
    if (!rows.length) h += '<p class="xl-none">' + esc(q || st.op ? X.noHit : X.emptyTab) + '</p>';
    var more = k === 'r' ? j.rejMore : (j.more[k] || 0); if (more && !q && !st.op) h += '<p class="xl-more">' + esc(f1(X.more, more)) + '</p>';
    box.innerHTML = h; box.scrollTop = 0;
    var on = B.querySelector('.xl-tabs .on'); if (on && on.scrollIntoView) on.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  }
  function save() {
    if (busy || !data || !data.total) return; busy = true; var keep = data; load(X.saving); cancel.hidden = true;
    send('xl_apply', { sig: keep.sig }).then(function (j) {
      busy = false; cancel.hidden = false;
      if (j && j.stale) { data = j; st = { tab: firstTab(j), op: '', q: '' }; return draw(X.stale); }
      if (!j || !j.ok) { data = keep; return draw((j && j.error) || (V.L && V.L.err)); }
      saved = true; step(3); var s = j.done, nw = parts([[s.c.new, X.u.c], [s.p.new, X.u.p], [s.l.new, X.u.l]]), up = parts([[s.c.upd, X.u.c], [s.p.upd, X.u.p]]);
      B.innerHTML = '<div class="xl-done"><span class="xl-ok">' + ic('check', 'w-8 h-8') + '</span><b>' + esc(X.done) + '</b><dl>' + (nw ? '<div><dt>' + esc(X.added) + '</dt><dd>' + esc(nw) + '</dd></div>' : '') + (up ? '<div><dt>' + esc(X.edited) + '</dt><dd>' + esc(up) + '</dd></div>' : '') + '</dl><p>' + esc(X.doneSub) + '</p></div>';
      back.hidden = true; go.hidden = false; go.disabled = false; go.textContent = X.reload; go.dataset.reload = '1';
    }).catch(function (e) { busy = false; cancel.hidden = false; data = keep; draw(e.message); });
  }
  btn.addEventListener('click', function () { if (!saved) home(''); d.showModal(); });
  d.querySelectorAll('[data-xl-close]').forEach(function (x) { x.addEventListener('click', function () { if (!busy) d.close(); }); });
  d.addEventListener('cancel', function (e) { if (busy) e.preventDefault(); });
  d.addEventListener('close', function () { if (saved) location.reload(); });
  inp.addEventListener('change', function () { pick(inp.files[0]); });
  drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); inp.click(); } });
  ['dragenter', 'dragover'].forEach(function (ev) { A.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('on'); }); });
  ['dragleave', 'drop'].forEach(function (ev) { A.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('on'); }); });
  A.addEventListener('drop', function (e) { var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]; if (f) pick(f); });
  back.addEventListener('click', function () { if (!busy) home(''); });
  go.addEventListener('click', function () { if (go.dataset.reload) return location.reload(); save(); });
  B.addEventListener('click', function (e) {
    var t = e.target.closest('[data-tab]'); if (t && !t.disabled) { st.tab = t.dataset.tab; st.op = ''; return list(); }
    var k = e.target.closest('[data-kpi]'); if (!k) return; var v = k.dataset.kpi;
    if (v === 'rej') { st.tab = 'r'; st.op = ''; return list(); }
    if (st.tab === 'r' || !(data.items[st.tab] || []).some(function (x) { return x.op === v; })) { var s = data.sum; st.tab = ['c', 'p', 'l'].filter(function (kk) { return (s[kk][v] || 0) > 0; })[0] || st.tab; st.op = v; }
    else st.op = st.op === v ? '' : v;
    list();
  });
  B.addEventListener('input', function (e) { if (e.target.id === 'xl-q') { st.q = e.target.value; list(); } });
})();
