/* معالج المحتوى: البداية السريعة والأهداف والمناسبات، ثم تحرير الأفكار وترتيبها */
(function () {
  function small(x, title, fields, done) { // نافذة صغيرة بحقول، تغلق بزرها أو بمفتاح Esc فقط
    var Z = x.C.z, d = document.createElement('dialog'); d.className = 'cpz-dlg'; d.setAttribute('aria-label', title);
    d.innerHTML = '<form method="dialog"><h3>' + x.esc(title) + '</h3>' + fields.map(function (f) { return '<label><span class="label">' + x.esc(f[1]) + '</span>' + (f[3] ? '<textarea class="input" rows="2" name="' + f[0] + '" maxlength="' + f[4] + '" dir="auto"></textarea>' : '<input class="input" name="' + f[0] + '" maxlength="' + f[4] + '" dir="auto">') + '</label>'; }).join('') + '<div class="cpz-row"><button type="submit" class="btn-primary">' + x.esc(Z.ok) + '</button><button type="button" class="btn-ghost" data-x>' + x.esc(Z.cancel) + '</button></div></form>';
    document.body.appendChild(d); var fm = d.querySelector('form'); fields.forEach(function (f) { fm.elements[f[0]].value = f[2] || ''; }); d.addEventListener('close', function () { d.remove(); }); d.querySelector('[data-x]').onclick = function () { d.close(); };
    fm.addEventListener('submit', function (e) { e.preventDefault(); var o = {}, b = fm.querySelector('[type=submit]'); fields.forEach(function (f) { o[f[0]] = fm.elements[f[0]].value.trim(); }); if (!o[fields[0][0]]) { fm.elements[fields[0][0]].focus(); return; } b.disabled = true; Promise.resolve(done(o)).then(function (ok) { b.disabled = false; if (ok !== false) d.close(); }); }); d.showModal(); }

  window.CPWiz = { start: function (x) {
    var W = x.W, C = x.C, Z = C.z, esc = x.esc, bar = document.getElementById('cpz-tools'), gb = document.getElementById('cpz-goal'); if (!Z || !bar || !gb) return;
    function opts(a, f) { return a.map(function (i, k) { return '<option value="' + f(i, k) + '">' + esc(Array.isArray(i) ? i[1] : i.n) + '</option>'; }).join(''); }
    function paint() { var n = Z.planL.length + Z.favL.length;
      bar.innerHTML = (n ? '<select class="input cpz-from" aria-label="' + esc(Z.dl) + '"><option value="">' + esc(Z.dl) + '…</option>' + (Z.favL.length ? '<optgroup label="' + esc(Z.favs) + '">' + opts(Z.favL, function (i, k) { return 'f' + k; }) + '</optgroup>' : '') + (Z.planL.length ? '<optgroup label="' + esc(Z.plans) + '">' + opts(Z.planL, function (i) { return 'p' + i[0]; }) + '</optgroup>' : '') + '</select>' : '')
        + '<button type="button" class="btn-ghost" data-z="save">' + esc(Z.save) + '</button>' + (Z.favL.length ? '<button type="button" class="btn-ghost" data-z="del" hidden>' + esc(Z.del) + '</button>' : '') + '<button type="button" class="btn-ghost" data-z="reset">' + esc(Z.reset) + '</button>'; }
    paint(); var fav = null;
    function use(s) { setTimeout(rec, 0); x.apply(Object.assign({}, x.collect(), { refsFull: undefined, prodsFull: undefined }, s, { goal: W.goal.value, name: W.name.value })); x.toast(Z.applied); W.goal.focus(); }
    bar.addEventListener('change', function (e) { var v = e.target.value; if (!v) return; var del = bar.querySelector('[data-z=del]'); fav = v[0] === 'f' ? Z.favL[+v.slice(1)] : null; if (del) del.hidden = !fav;
      if (fav) return use(Object.assign({ refsFull: [], prodsFull: [] }, fav.s)); e.target.disabled = true;
      x.post({ action: 'fromplan', src: v.slice(1) }).then(function (j) { e.target.disabled = false; if (!j.ok) return x.toast(j.error || C.t.err, 'error'); use(j.s); }).catch(function () { e.target.disabled = false; x.toast(C.t.offline, 'error'); }); });
    bar.addEventListener('click', function (e) { var b = e.target.closest('[data-z]'); if (!b) return;
      if (b.dataset.z === 'save') small(x, Z.save, [['name', Z.saveN, fav ? fav.n : '', 0, 60]], function (o) { return x.post({ action: 'favsave', name: o.name, data: JSON.stringify(x.collect()) }).then(function (j) { if (!j.ok) { x.toast(j.error || C.t.err, 'error'); return false; } Z.favL = j.favs; paint(); x.toast(Z.saved); }).catch(function () { x.toast(C.t.offline, 'error'); return false; }); });
      else if (b.dataset.z === 'del' && fav) x.post({ action: 'favdel', name: fav.n }).then(function (j) { if (j.ok) { Z.favL = j.favs; fav = null; paint(); } }).catch(function () { x.toast(C.t.offline, 'error'); });
      else if (b.dataset.z === 'reset') x.ask(Z.resetAsk).then(function (ok) { if (ok) x.clear().then(function (j) { if (j && j.ok) location.reload(); }).catch(function () { x.toast(C.t.offline, 'error'); }); }); });
    // الأهداف والمناسبات: تكتب نصًا ظاهرًا في خانة الهدف، يعدّله المستخدم كما يشاء
    gb.innerHTML = '<div class="cpz-ch"><small>' + esc(Z.goals) + '</small>' + Z.goalL.map(function (g, i) { return '<button type="button" data-g="' + i + '">' + esc(g[0]) + '</button>'; }).join('') + '</div>' + (Z.occL.length ? '<div class="cpz-ch"><small>' + esc(Z.occ) + '</small>' + Z.occL.map(function (o, i) { return '<button type="button" data-o="' + i + '" aria-pressed="false">' + esc(o[0]) + ' <i>' + esc(o[2]) + '</i></button>'; }).join('') + '</div>' : '') + '<div id="cpz-tip" aria-live="polite"></div>';
    function occ(i) { return x.fmt(Z.occLine, Z.occL[i][0], Z.occL[i][2]); }
    function goalSet(v) { W.goal.value = v; W.goal.dispatchEvent(new Event('input', { bubbles: true })); }
    function svcHit() { var g = W.goal.value.toLowerCase(), all = [].slice.call(W.querySelectorAll('[name=services]')); var h = all.filter(function (c) { var n = c.value.toLowerCase().trim(); return n.length > 3 && g.indexOf(n) >= 0; }); return h.length && h.length < all.filter(function (c) { return c.checked; }).length ? h : []; }
    function tip() { var g = W.goal.value.trim(), t = document.getElementById('cpz-tip'), h = g ? svcHit() : [];
      t.innerHTML = (g && g.split(/\s+/).length < 7 ? '<p>' + esc(Z.vague) + '</p>' : '') + (h.length ? '<button type="button" data-svcs>' + esc(x.fmt(Z.svc, h.map(function (c) { return c.value; }).join(C.rtl ? '، ' : ', '))) + '</button>' : '');
      gb.querySelectorAll('[data-o]').forEach(function (b) { b.setAttribute('aria-pressed', g.indexOf(occ(+b.dataset.o)) >= 0); }); }
    W.goal.addEventListener('input', tip); tip();
    gb.addEventListener('click', function (e) { var b = e.target.closest('button'); if (!b) return;
      if (b.dataset.g) { goalSet(Z.goalL[+b.dataset.g][1]); var a = W.goal.value.indexOf('['), z = W.goal.value.indexOf(']'); W.goal.focus(); if (a >= 0) W.goal.setSelectionRange(a, z + 1); }
      else if (b.dataset.o) { var l = occ(+b.dataset.o), v = W.goal.value; goalSet(v.indexOf(l) >= 0 ? v.replace(l, '').replace(/\n+$/, '') : (v.trim() ? v.replace(/\s+$/, '') + '\n' : '') + l); }
      else if ('svcs' in b.dataset) { var h = svcHit(), n = h.map(function (c) { return c.value; }); W.querySelectorAll('[name=services]').forEach(function (c) { c.checked = h.indexOf(c) >= 0; }); x.save(); x.toast(x.fmt(Z.svcOk, n.join(C.rtl ? '، ' : ', '))); tip(); } });
    // العدد من المدة
    var cl = W.count.closest('label'), d = document.createElement('div'); d.className = 'cpz-wk'; d.innerHTML = '<span>' + esc(Z.weeks) + '</span><input type="number" min="1" max="26" value="2" class="input" aria-label="' + esc(Z.w) + '"><span>' + esc(Z.w) + ' ×</span><input type="number" min="1" max="14" value="3" class="input" aria-label="' + esc(Z.pw) + '"><span>' + esc(Z.pw) + '</span>'; cl.after(d);
    var box = document.createElement('div'); cl.before(box); box.append(cl, d);
    d.addEventListener('input', function (e) { e.stopPropagation(); var i = d.querySelectorAll('input'), n = Math.min(200, Math.max(1, (+i[0].value || 0) * (+i[1].value || 0))); W.count.value = n; W.count.dispatchEvent(new Event('input', { bubbles: true })); });
    // المقاس المناسب للمنصات المختارة يُميَّز في خطوة الشكل، والاختيار يبقى للمستخدم
    var FIT = { tiktok: '9:16', snapchat: '9:16', twitter: '1:1' };
    function rec() { var on = {}; W.querySelectorAll('[name=pf]:checked').forEach(function (c) { on[FIT[c.value] || '4:5'] = 1; }); W.querySelectorAll('[name=aspect]').forEach(function (c) { var l = c.closest('label'), b = l.querySelector('.cpz-rec'); if (on[c.value] && !b) { b = document.createElement('small'); b.className = 'cpz-rec'; b.textContent = Z.fit; l.append(b); } else if (!on[c.value] && b) b.remove(); }); }
    W.addEventListener('change', function (e) { if (e.target.name === 'pf') rec(); }); rec();
    // مراجعة مباشرة بإعدادات ملف الشركة
    var nx = document.getElementById('cp-next'), q = document.createElement('button'); q.type = 'button'; q.className = 'btn-ghost cpz-q'; q.textContent = Z.quick; q.title = Z.quickH; nx.before(q);
    q.onclick = function () { for (var i = 0; i < x.last; i++) if (!x.okStep(i)) return; x.show(x.last); };
    function vis() { q.hidden = nx.classList.contains('hidden') || !W.querySelector('[data-step="0"]:not(.hidden)'); } new MutationObserver(vis).observe(W.querySelector('[data-step="0"]'), { attributes: true, attributeFilter: ['class'] }); vis();
  } };

  /* ---------- الأفكار ---------- */
  var X = null, sel = {}, drag = null;
  function ic(n) { return X.uic(n, 'w-4 h-4'); }
  function act(d, b) { if (b) b.disabled = true; return X.post(d).then(function (j) { if (b) b.disabled = false; if (!j.ok) { X.toast(j.error || X.T.err, 'error'); if (j.stale) X.reload(); return false; } X.prog(j); X.reload(); }).catch(function () { if (b) b.disabled = false; X.toast(X.T.offline, 'error'); return false; }); }
  function order() { return [].map.call(X.root.querySelectorAll('.cpi'), function (c) { return +c.dataset.id; }); }
  function form(t, title, id) { var Z = X.C.z; t = t || {}; small(X, title, [['title', Z.fT, t.title, 1, 300], ['angle', Z.fA, t.angle, 1, 300], ['service', Z.fS, t.service, 0, 150], ['audience', Z.fU, t.audience, 0, 150]], function (o) { return act({ action: id ? 'topicsave' : 'topicadd', id: id || '', f: JSON.stringify(o) }); }); }
  var all = [];
  function bind(r) { if (r._cpi) return; r._cpi = 1;
    r.addEventListener('click', function (e) { if (!X || !r.querySelector('.cpi-bar')) return; var b = e.target.closest('[data-i]'); if (!b) return; var c = b.closest('.cpi'), id = c && +c.dataset.id, Z = X.C.z, k = b.dataset.i;
      if (k === 'add') form(null, Z.newT); else if (k === 'edit') form((all.filter(function (i) { return i.id === id; })[0] || {}).topic, Z.edT, id);
      else if (k === 'swap') X.ask(Z.swapAsk).then(function (ok) { if (ok) { c.classList.add('busy'); act({ action: 'topicswap', id: id }, b).then(function () { c.classList.remove('busy'); }); } });
      else if (k === 'up' || k === 'down') { var s = k === 'up' ? c.previousElementSibling : c.nextElementSibling; if (!s || !s.classList.contains('cpi')) return; if (k === 'up') s.before(c); else s.after(c); act({ action: 'topicorder', f: JSON.stringify(order()) }); }
      else if (k === 'deln') { var ids = Object.keys(sel).map(Number); X.ask(X.fmt(Z.delAsk, ids.length), { danger: true }).then(function (ok) { if (ok) act({ action: 'topicsdel', f: JSON.stringify(ids) }).then(function (r1) { if (r1 !== false) sel = {}; }); }); } });
    r.addEventListener('change', function (e) { var c = e.target; if (!c.matches('[data-isel],[data-iall]')) return; if (c.matches('[data-iall]')) { sel = {}; if (c.checked) all.forEach(function (i) { sel[i.id] = 1; }); r.querySelectorAll('[data-isel]').forEach(function (y) { y.checked = c.checked; }); } else { var id = +c.closest('.cpi').dataset.id; if (c.checked) sel[id] = 1; else delete sel[id]; } bar(r); });
    // سحب من المقبض بالفأرة أو اللمس
    r.addEventListener('pointerdown', function (e) { var h = e.target.closest('.cpi-g'); if (!h) return; e.preventDefault(); var c = h.closest('.cpi'); drag = { c: c, o: order().join() }; c.classList.add('drag'); h.setPointerCapture(e.pointerId); });
    r.addEventListener('pointermove', function (e) { if (!drag) return; var y = e.clientY; if (y < 90) scrollBy(0, -12); else if (y > innerHeight - 70) scrollBy(0, 12); [].some.call(r.querySelectorAll('.cpi'), function (c) { if (c === drag.c) return false; var q = c.getBoundingClientRect(); if (y < q.top || y > q.bottom) return false; if (y < q.top + q.height / 2) c.before(drag.c); else c.after(drag.c); return true; }); });
    function end() { if (!drag) return; var d = drag; drag = null; d.c.classList.remove('drag'); if (order().join() !== d.o) act({ action: 'topicorder', f: JSON.stringify(order()) }); }
    r.addEventListener('pointerup', end); r.addEventListener('pointercancel', end); }
  function bar(r) { var n = Object.keys(sel).length, b = r.querySelector('[data-i=deln]'), s = r.querySelector('.cpi-n'), a = r.querySelector('[data-iall]'); if (!b) return; b.hidden = !n; s.textContent = n ? X.fmt(X.C.z.nsel, n) : X.C.z.sel; a.checked = n > 0 && n === all.length; a.indeterminate = n > 0 && n < all.length; }
  window.CPIdeas = { html: function (ts, x) { X = x; all = ts; var T = x.T, Z = x.C.z, e = x.esc; bind(x.root); var s = {}; ts.forEach(function (i) { if (sel[i.id]) s[i.id] = 1; }); sel = s; setTimeout(function () { bar(x.root); }, 0);
    return '<div class="cpi-bar"><label><input type="checkbox" data-iall><span class="cpi-n"></span></label><button type="button" class="btn-ghost cpi-d" data-i="deln" hidden>' + e(Z.delN) + '</button><button type="button" class="btn-ghost" data-i="add">+ ' + e(Z.add) + '</button></div>' + ts.map(function (it, n) { var t = it.topic || {}, w = function (k, l, i, dis) { return '<button type="button" data-i="' + k + '" title="' + e(l) + '" aria-label="' + e(l) + '"' + (dis ? ' disabled' : '') + '>' + i + '</button>'; };
      return '<article class="card cpi" data-id="' + it.id + '"><span class="cpi-g" title="' + e(Z.grab) + '" aria-hidden="true">⠿</span><input type="checkbox" data-isel aria-label="' + (n + 1) + '"' + (sel[it.id] ? ' checked' : '') + '><span class="cpi-q">' + (n + 1) + '</span><div class="cpi-t"><b dir="auto">' + e(t.title || '') + '</b>' + (t.angle ? '<p dir="auto">' + e(t.angle) + '</p>' : '') + '<div>' + [t.service, t.audience, T.catN[t.objective] || t.objective, T.catN[t.category] || t.category].filter(Boolean).map(function (v) { return '<span>' + e(v) + '</span>'; }).join('') + (it.sim ? '<span class="cpx-sim">' + e(x.fmt(T.simT, it.sim)) + '</span>' : '') + '</div></div><div class="cpi-a">' + w('up', Z.up, '↑', !n) + w('down', Z.down, '↓', n === ts.length - 1) + w('edit', Z.edit, ic('pencil')) + (x.C.canAi ? w('swap', Z.swap, ic('refresh')) : '') + '<button type="button" data-deltopic class="cpi-x" title="' + e(T.rejectTopic) + '" aria-label="' + e(T.rejectTopic) + '">' + ic('trash') + '</button></div></article>'; }).join(''); } };
})();
