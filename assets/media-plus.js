/* المكتبة: التصفية والمجلدات الذكية، والتسميات والحالة والحقوق، والإصدارات والسجل، والتسمية الجماعية، والضغط، وتقرير المساحة.
   Explorer في media.js يمرر أدواته في c، ويستدعي ما يعيده هذا الملف */
window.MediaPlus = function (c) {
  var M = c.M, S = c.S, X = S.x || {}, st = c.st, esc = c.esc, fmt = c.fmt, size = c.size, pk = !!c.opt.picker;
  st.dirx = st.dirx || { c: {}, pin: [] }; st.smart = st.smart || []; st.x = st.x || {};
  var two = function (s) { var a = [].slice.call(arguments, 1); return String(s).replace(/%(\d)\$s/g, function (_, i) { return a[i - 1]; }); };
  var bd = function (h) { return '<bdi dir="ltr">' + h + '</bdi>'; }, keys = Object.keys, has = function () { return keys(st.x).length > 0; };
  var FK = [['kind', 'fKind', 'oKind'], ['size', 'fSize', 'oSize'], ['shape', 'fShape', 'oShape'], ['state', 'fState', 'oState'], ['label', 'fLabel', ''], ['used', 'fUsed', 'oUsed'], ['rights', 'fRights', 'oRights']];
  var opts = function (f) { if (f[2]) return X[f[2]]; var o = {}; X.labels.forEach(function (l, i) { if (i) o[i] = l; }); return o; };
  function dlg(title, body, cls) { var d = document.createElement('dialog'); d.className = 'wsx-dlg mxp ' + (cls || ''); d.innerHTML = '<div class="mxp-h"><b>' + esc(title) + '</b><button type="button" class="x" aria-label="' + esc(S.closeL) + '">✕</button></div>' + body; d.setAttribute('aria-label', title);
    d.querySelector('.x').onclick = function () { d.close(); }; d.addEventListener('close', function () { d.remove(); c.foc(); }); d.addEventListener('keydown', function (e) { e.stopPropagation(); }); c.layer().appendChild(d); d.showModal(); return d; }
  var refresh = function () { c.stale(); return c.load(); };
  var expired = function (f) { return f.rights && f.rights < X.today; }, soon = function (f) { return f.rights && !expired(f) && f.rights <= X.soon; };

  /* ---------- العلامات على العناصر ---------- */
  function marks(f) { return (f.label ? '<i class="mxp-dot l' + f.label + '" role="img" aria-label="' + esc(X.labels[f.label]) + '" title="' + esc(X.labels[f.label]) + '"></i>' : '') + (f.state ? '<span class="mxp-st ' + f.state + '">' + esc(X.states[f.state]) + '</span>' : '') + (expired(f) || soon(f) ? '<span class="mxp-st ' + (expired(f) ? 'exp' : 'soon') + '" title="' + esc(fmt(X.rTo, f.rights)) + '">' + esc(expired(f) ? X.rExp : X.rSoon) + '</span>' : ''); }
  var COL = ['', ['#E5484D', '#F07A7E'], ['#E8791B', '#F59A4C'], ['#D9A800', '#F2CC3A'], ['#2E9E5B', '#55C482'], ['#2F7DD1', '#5FA5EE'], ['#8250C9', '#A67DE3']];
  function dirIc(svg, p) { var n = (st.dirx.c || {})[p], k = n && COL[n]; return k ? svg.replace('#F5B83D', k[0]).replace('#FFCD5C', k[1]) : svg; }

  /* ---------- التصفية ---------- */
  function filterBtn() { var n = keys(st.x).length; return '<button type="button" class="mxp-f' + (n ? ' on' : '') + '" title="' + esc(X.filter) + '" aria-label="' + esc(n ? fmt(X.filterN, n) : X.filter) + '" data-px="filter" aria-pressed="' + !!n + '">' + uic('sliders', 'w-4 h-4') + (n ? '<span>' + n + '</span>' : '') + '</button>' + (n ? '<button type="button" class="mxp-f x" data-px="clear" title="' + esc(X.clear) + '" aria-label="' + esc(X.clear) + '">✕</button>' : ''); }
  function setX(x, q, loc) { st.x = x; if (q != null) { st.q = q; var i = c.win.querySelector('.mx-q'); if (i) i.value = q; } st.sel = []; if (loc) return c.go(loc); return c.load(true); }
  function filterDlg() {
    var cur = Object.assign({}, st.x), sel = function (f) { var o = opts(f); return '<fieldset><legend>' + esc(X[f[1]]) + '</legend><div class="mxp-ch" data-f="' + f[0] + '">' + ['<button type="button" data-v="" aria-pressed="' + !cur[f[0]] + '">' + esc(X.any) + '</button>'].concat(keys(o).map(function (k) { return '<button type="button" data-v="' + k + '" aria-pressed="' + (cur[f[0]] === k) + '">' + (f[0] === 'label' ? '<i class="mxp-dot l' + k + '"></i>' : '') + esc(o[k]) + '</button>'; })).join('') + '</div></fieldset>'; };
    var d = dlg(X.filter, '<div class="mxp-b">' + FK.map(sel).join('') + '<div class="mxp-2"><label>' + esc(X.from) + '<input type="date" class="input" name="from" value="' + esc(cur.from || '') + '"></label><label>' + esc(X.to) + '<input type="date" class="input" name="to" value="' + esc(cur.to || '') + '"></label></div></div><div class="mxp-ft"><button type="button" class="btn-primary" data-ok>' + esc(X.apply) + '</button>' + (M.canEdit && !pk ? '<button type="button" class="btn-ghost" data-save>' + esc(X.saveS) + '</button>' : '') + '<button type="button" class="btn-ghost" data-no>' + esc(X.clear) + '</button></div>', 'wide');
    if (window.DPick) DPick.enhance(d); var rd = function () { ['from', 'to'].forEach(function (k) { var v = d.querySelector('[name=' + k + ']').value; if (v) cur[k] = v; else delete cur[k]; }); return cur; };
    d.addEventListener('click', function (e) { var b = e.target.closest('[data-v]'); if (b) { var g = b.parentNode, f = g.dataset.f; if (b.dataset.v) cur[f] = b.dataset.v; else delete cur[f]; [].forEach.call(g.children, function (y) { y.setAttribute('aria-pressed', String(y === b)); }); return; }
      if (e.target.closest('[data-ok]')) { rd(); d.close(); return setX(cur, null, st.loc.t === 'trash' || st.loc.t === 'od' ? { t: 'every', f: '' } : null); } if (e.target.closest('[data-no]')) { d.close(); return setX({}); }
      if (e.target.closest('[data-save]')) { rd(); if (!keys(cur).length && !st.q) return c.toast(X.any, 'err'); d.close(); c.askText(X.smartN, '', S.create).then(function (n) { if (n) c.post({ action: 'smart_add', name: n, q: st.q, x: JSON.stringify(cur) }).then(function (j) { if (!j.ok) return; c.toast(X.smartOk, 'ok'); c.stale(); setX(cur, null, { t: 'every', f: '' }); }); }); } });
  }

  /* ---------- الشريط الجانبي: المثبتة والذكية والحقوق ---------- */
  function nav(row) {
    var h = '', pins = (st.dirx.pin || []).filter(function (p) { return keys(st.folders).some(function (x) { return x === p || x.indexOf(p + '/') === 0; }); }), hd = function (t) { return '</div><div class="px-3 pt-4 pb-1 text-[11px] font-semibold uppercase tracking-wide text-ink-400">' + esc(t) + '</div><div class="px-1.5 space-y-px">'; }, sx = JSON.stringify(st.x);
    if (pins.length) h += hd(X.pins) + pins.map(function (p) { return row('data-gof="' + esc(p) + '" data-drop="' + esc(p) + '"', uic('star', 'w-4 h-4'), c.fname(p), null, st.loc.t === 'folder' && st.loc.f === p); }).join('');
    var sm = st.smart.map(function (s, i) { return row('data-px="smart" data-i="' + i + '"', uic('spark', 'w-4 h-4'), s.n, null, has() && st.q === s.q && sx === JSON.stringify(s.x)); });
    if (st.rightsN) sm.unshift(row('data-px="rnav"', uic('clock', 'w-4 h-4'), X.rNav, st.rightsN, st.x.rights === 'soon')); if (sm.length) h += hd(X.smart) + sm.join(''); return h;
  }

  /* ---------- لوحة الملف ---------- */
  function pane(f, tr) {
    var ed = M.canEdit && !tr, stl = keys(X.states).filter(function (k) { return k !== 'ok' || M.canLock || f.state === 'ok'; }), lk = f.lock && (st.lockWhy || {})['f' + f.id];
    return (lk && (lk[0] || lk[1]) ? '<p class="mxp-lk">' + uic('lock', 'w-4 h-4') + '<span>' + c.bdi(lk[0] || S.stLock) + (lk[1] ? ' · ' + c.bdi(lk[1]) : '') + '</span></p>' : '') + (expired(f) || soon(f) ? '<p class="mxp-w">' + esc(expired(f) ? X.rExp : X.rSoon) + ' · ' + bd(esc(f.rights)) + '</p>' : '')
      + (ed ? '<div class="mxp-dots" role="group" aria-label="' + esc(X.label) + '">' + X.labels.map(function (l, i) { return '<button type="button" data-px="lb" data-v="' + i + '" class="l' + i + '" aria-pressed="' + (f.label === i) + '" title="' + esc(l) + '" aria-label="' + esc(l) + '"></button>'; }).join('') + '</div><label class="mxp-l">' + esc(X.state) + '<select class="input" data-pm="state"' + (f.state === 'ok' && !M.canLock ? ' disabled' : '') + '>' + stl.map(function (k) { return '<option value="' + k + '"' + (k === f.state ? ' selected' : '') + '>' + esc(X.states[k]) + '</option>'; }).join('') + '</select></label>'
        + '<label class="mxp-l">' + esc(X.note) + '<textarea class="input" rows="2" maxlength="1000" dir="auto" data-pm="note">' + esc(f.note) + '</textarea></label><label class="mxp-l">' + esc(X.rights) + '<input type="date" class="input" data-dp-empty="' + esc(X.rightsNo) + '" data-pm="rights" value="' + esc(f.rights) + '"></label>' + (f.rights ? '<button type="button" class="mxp-a" data-px="rx">' + esc(X.rightsX) + '</button>' : '')
        : (f.note ? '<p class="mxp-n" dir="auto">' + esc(f.note) + '</p>' : ''))
      + (tr ? '' : '<div class="mxp-tabs"><button type="button" data-px="vers" aria-expanded="false">' + uic('layers', 'w-4 h-4') + esc(X.vers) + (f.rev ? '<b></b>' : '') + '</button><button type="button" data-px="hist" aria-expanded="false">' + uic('clock', 'w-4 h-4') + esc(X.hist) + '</button></div><div class="mxp-more" aria-live="polite"></div>');
  }
  function paneOn(p) { if (window.DPick) DPick.enhance(p); }
  function one() { var f = c.selFiles(); return f.length === 1 ? f[0] : null; }
  function more(b, k) {
    var f = one(), box = c.win.querySelector('.mxp-more'); if (!f || !box) return; var open = b.getAttribute('aria-expanded') === 'true'; [].forEach.call(b.parentNode.children, function (y) { y.setAttribute('aria-expanded', 'false'); }); box.innerHTML = ''; if (open) return; b.setAttribute('aria-expanded', 'true'); box.innerHTML = '<div class="mi-sk"></div>';
    fetch(M.page + '&ajax=more&id=' + f.id, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { var g = one(); if (!g || g.id !== f.id || !box.isConnected || b.getAttribute('aria-expanded') !== 'true') return; if (!j.ok) throw 0;
      if (k === 'hist') { box.innerHTML = '<ol class="mxp-hs">' + j.hist.map(function (x) { return '<li><b>' + esc(x.what) + '</b>' + (x.info ? '<span>' + c.bdi(x.info) + '</span>' : '') + '<small>' + (x.by ? c.bdi(x.by) + ' · ' : '') + esc(c.when(x.ts)) + '</small></li>'; }).join('') + '</ol>'; return; }
      box.innerHTML = (M.canEdit ? '<button type="button" class="btn-ghost !py-1 text-xs w-full" data-px="rep">' + esc(X.replace) + '</button>' : '') + (j.vers.length ? '<ul class="mxp-vs">' + j.vers.map(function (v) { return '<li><a href="' + esc(v.url) + '" target="_blank" rel="noopener">' + (v.kind === 'image' ? '<img src="' + esc(v.url) + '" alt="" loading="lazy">' : uic(v.kind === 'video' ? 'film' : 'file', 'w-5 h-5')) + '</a><span>' + bd(size(v.size) + (v.w ? ' · ' + v.w + '×' + v.h : '')) + '<small>' + (v.by ? c.bdi(v.by) + ' · ' : '') + esc(c.when(v.ts)) + '</small></span>' + (M.canEdit ? '<button type="button" class="btn-ghost !py-1 text-xs" data-px="vback" data-v="' + v.id + '">' + esc(X.versB) + '</button>' : '') + '</li>'; }).join('') + '</ul>' : '<p class="mxp-n">' + esc(X.versE) + '</p>');
    }).catch(function () { if (box.isConnected) box.innerHTML = '<p class="mxp-n" role="alert">' + esc(S.loadErr) + '</p>'; });
  }
  function meta(ids, f, v, msg) { return c.post({ action: 'meta', 'ids[]': ids, field: f, value: v }).then(function (j) { if (j.ok) c.toast(msg || X.savedM, 'ok'); return f === 'rights' ? refresh() : c.load(true); }); }
  function replace(f) { var i = document.createElement('input'); i.type = 'file'; i.accept = f.mime.split('/')[0] === 'application' ? '' : f.mime.split('/')[0] + '/*'; i.onchange = function () { if (i.files[0]) c.upRow(i.files[0], f); }; i.click(); }

  /* ---------- تسمية جماعية ---------- */
  function renameMany() {
    var fs = c.selFiles().filter(function (f) { return !c.lockOf('f' + f.id); }); if (!fs.length) return c.toast(S.lockAll, 'err'); if (fs.length > 500) fs = fs.slice(0, 500);
    var d = dlg(X.renMany, '<div class="mxp-b"><label class="mxp-l">' + esc(X.pat) + '<input class="input" name="p" dir="auto" maxlength="120" value="{name}"></label><p class="mxp-n">' + esc(X.patH) + '</p><div class="mxp-2"><label>' + esc(X.find) + '<input class="input" name="a" dir="auto" maxlength="80"></label><label>' + esc(X.repl) + '<input class="input" name="b" dir="auto" maxlength="80"></label></div><label class="mxp-l">' + esc(X.startN) + '<input class="input" name="s" type="number" min="0" max="99999" value="1" dir="ltr"></label><b class="mxp-t">' + esc(X.prev) + '</b><ul class="mxp-pv"></ul></div><div class="mxp-ft"><button type="button" class="btn-primary" data-ok></button></div>', 'wide'), g = function (n) { return d.querySelector('[name=' + n + ']').value; }, ok = d.querySelector('[data-ok]');
    function calc() { var s = parseInt(g('s'), 10) || 0, w = String(s + fs.length - 1).length, o = {}; fs.forEach(function (f, i) { var m = /^(.*?)(\.[a-z0-9]{1,5})?$/i.exec(f.name), n = m[1]; if (g('a')) n = n.split(g('a')).join(g('b')); var dt = new Date(f.ts * 1000), z = String(s + i); while (z.length < w) z = '0' + z; n = (g('p') || '{name}').split('{name}').join(n).split('{n}').join(z).split('{date}').join(dt.getFullYear() + '-' + ('0' + (dt.getMonth() + 1)).slice(-2) + '-' + ('0' + dt.getDate()).slice(-2)).replace(/[\/\\]/g, '-').trim(); if (n && n + (m[2] || '') !== f.name) o[f.id] = n + (m[2] || ''); }); return o; }
    function paint() { var o = calc(), n = keys(o).length; d.querySelector('.mxp-pv').innerHTML = fs.slice(0, 6).map(function (f) { return '<li><s>' + c.bdi(f.name) + '</s>' + c.bdi(o[f.id] || f.name) + '</li>'; }).join('') + (fs.length > 6 ? '<li>…</li>' : ''); ok.textContent = X.doRen + (n ? ' (' + n + ')' : ''); ok.disabled = !n; }
    d.addEventListener('input', paint); paint(); d.querySelector('[name=p]').focus();
    ok.onclick = function () { ok.disabled = true; c.post({ action: 'rename_many', names: JSON.stringify(calc()) }).then(function (j) { if (!j.ok) return paint(); d.close(); c.load(); if (!j.n) return c.toast(X.renNo, 'ok'); c.undoToast(fmt(X.renOk, c.cnt(j.n, 'nF')), function () { c.post({ action: 'rename_many', names: JSON.stringify(j.was) }).then(function (r) { if (r.ok) c.toast(S.undone, 'ok'); c.load(); }); }); }); };
  }

  /* ---------- ضغط وتحويل ---------- */
  function optimize() {
    var ids = c.selFiles().filter(function (f) { return /^image\/(jpeg|png|webp)$/.test(f.mime) && !c.lockOf('f' + f.id); }).map(function (f) { return f.id; }); if (!ids.length) return c.toast(X.optNo, 'err');
    var d = dlg(X.opt, '<div class="mxp-b"><p class="mxp-n">' + esc(X.optH) + '</p><div class="mxp-2"><label>' + esc(X.optF) + '<select class="input" name="f"><option value="">' + esc(X.optK) + '</option><option value="jpg">JPG</option><option value="webp">WebP</option><option value="png">PNG</option></select></label><label>' + esc(X.optM) + '<select class="input" name="m"><option value="0">' + esc(X.optM0) + '</option><option value="2048">2048 px</option><option value="1600">1600 px</option><option value="1080">1080 px</option></select></label></div><p class="mxp-n" data-j hidden>' + esc(X.optJ) + '</p><p class="mxp-r" role="status"></p></div><div class="mxp-ft"><button type="button" class="btn-ghost" data-try>' + esc(X.optC) + '</button><button type="button" class="btn-primary" data-ok>' + esc(X.optGo) + '</button></div>'), q = function (s) { return d.querySelector(s); }, R = q('.mxp-r'), busy = false;
    function all(dry) { var i = 0, o = []; return (function next() { if (i >= ids.length || !d.isConnected) return Promise.resolve(o); R.textContent = two(X.work, Math.min(i + 3, ids.length), ids.length); var p = ids.slice(i, i + 3); i += 3; return c.post({ action: 'optimize', 'ids[]': p, fmt: q('[name=f]').value, max: q('[name=m]').value, dry: dry ? 1 : '' }).then(function (j) { if (!j.ok) return o; o = o.concat(j.items); return next(); }); })(); }
    function lock(b) { busy = b; [].forEach.call(d.querySelectorAll('.mxp-ft button, select'), function (y) { y.disabled = b; }); }
    q('[name=f]').onchange = function () { q('[data-j]').hidden = this.value !== 'jpg'; R.textContent = ''; }; q('[name=m]').onchange = function () { R.textContent = ''; };
    var sum = function (o, k) { return o.reduce(function (a, y) { return a + (y[k] || 0); }, 0); };
    q('[data-try]').onclick = function () { if (busy) return; lock(true); all(true).then(function (o) { lock(false); var a = sum(o, 'was'), b = sum(o, 'now'); var why = o.filter(function (y) { return y.why; }).map(function (y) { return y.why; })[0]; R.innerHTML = o.some(function (y) { return !y.skip; }) ? two(esc(X.optWas), bd(size(a)), bd(size(b)), bd((a ? Math.round((a - b) / a * 100) : 0) + '%')) : esc(X.optNo + (why ? ' ' + why + '.' : '')); }); };
    q('[data-ok]').onclick = function () { if (busy) return; lock(true); all(false).then(function (o) { var g = o.filter(function (y) { return !y.skip; }); if (!d.isConnected) return refresh(); if (!g.length) { lock(false); var w = o.filter(function (y) { return y.why; })[0]; R.textContent = X.optNo + (w ? ' ' + w.why + '.' : ''); return; } d.close(); c.toast(two(X.optOk, c.cnt(g.length, 'nP'), size(Math.max(0, sum(g, 'was') - sum(g, 'now')))), 'ok'); refresh(); }); };
  }

  /* ---------- تقرير المساحة ---------- */
  function report() {
    var d = dlg(X.report, '<div class="mxp-b mxp-rp"><div class="mi-sk"></div><div class="mi-sk"></div><div class="mi-sk"></div></div>', 'wide'), b = d.querySelector('.mxp-b');
    fetch(M.page + '&ajax=report', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw 0; var mx = Math.max(1, j.big.length ? j.big[0].size : 1);
      var row = function (l, v, go) { return '<li><span>' + esc(l) + '</span><small>' + esc(c.cnt(v[0], 'nF')) + '</small><b>' + bd(size(v[1])) + '</b>' + (go && v[0] ? '<button type="button" class="btn-ghost !py-1 text-xs" data-go2="' + go + '">' + esc(X.show) + '</button>' : '<i></i>') + '</li>'; };
      b.innerHTML = '<ul class="mxp-sum">' + row(X.rAll, j.all, '') + row(X.rUn, j.unused, 'un') + row(X.rDup, j.dup, 'dup') + row(X.rTr, j.trash, 'trash') + row(X.rVer, j.vers, '') + '</ul><p class="mxp-n">' + esc(X.rNote) + '</p>' + (j.big.length ? '<b class="mxp-t">' + esc(X.rBig) + '</b><ul class="mxp-big">' + j.big.map(function (f) { return '<li><button type="button" data-open="' + f.id + '" data-n="' + esc(f.name) + '"><span>' + c.bdi(f.name) + '</span><b>' + bd(size(f.size)) + '</b><i style="width:' + Math.max(2, Math.round(f.size / mx * 100)) + '%"></i></button></li>'; }).join('') + '</ul>' : '');
    }).catch(function () { b.innerHTML = '<p class="mxp-n" role="alert">' + esc(S.loadErr) + '</p>'; });
    d.addEventListener('click', function (e) { var g = e.target.closest('[data-go2]'), o = e.target.closest('[data-open]'); if (g) { d.close(); if (g.dataset.go2 === 'un') { st.sort = ['size', -1]; return setX({ used: '0' }, '', { t: 'every', f: '' }); } return setX({}, '', { t: g.dataset.go2, f: '' }); } if (o) { d.close(); setX({}, o.dataset.n, { t: 'every', f: '' }).then(function () { st.sel = ['f' + o.dataset.open]; c.refreshSel(); }); } });
  }

  /* ---------- أسماء موجودة عند الرفع ---------- */
  function clash(jobs) { // [{file, folder}] → الوظائف بعد قرار المستخدم
    var l = jobs.map(function (j) { return [j.folder, j.file.name]; }); if (!l.length || l.length > 500) return Promise.resolve(jobs);
    return c.post({ action: 'clash', list: JSON.stringify(l) }).then(function (j) { var hit = j.ok && j.hit || {}, ks = keys(hit); if (!ks.length) return jobs; var kd = function (f) { var k = (f.type || '').split('/')[0]; return k === 'image' || k === 'video' || k === 'audio' ? k : 'doc'; };
      return new Promise(function (res) { var out = null, d = dlg(X.clT, '<div class="mxp-b"><p>' + esc(fmt(X.clN, c.cnt(ks.length, 'nF'))) + '</p><ul class="mxp-pv">' + ks.slice(0, 4).map(function (k) { return '<li>' + c.bdi(jobs[k].file.name) + '</li>'; }).join('') + (ks.length > 4 ? '<li>…</li>' : '') + '</ul><div class="mxp-cl">' + [['rep', X.clR, X.clRh], ['keep', X.clK, X.clKh], ['skip', X.clS, '']].map(function (o) { return '<button type="button" data-o="' + o[0] + '"><b>' + esc(o[1]) + '</b>' + (o[2] ? '<small>' + esc(o[2]) + '</small>' : '') + '</button>'; }).join('') + '</div><p class="mxp-n">' + esc(X.clL) + '</p></div>');
        d.addEventListener('click', function (e) { var b = e.target.closest('[data-o]'); if (!b) return; var o = b.dataset.o; out = jobs.filter(function (x, i) { return o !== 'skip' || !hit[i]; }); if (o === 'rep') jobs.forEach(function (x, i) { if (hit[i] && !hit[i].lock && hit[i].kind === kd(x.file)) x.rep = hit[i].id; }); d.close(); });
        d.addEventListener('close', function () { res(out || []); }); }); });
  }

  /* ---------- الأوامر والقوائم ---------- */
  function run(cmd) {
    var m; if ((m = /^lb-(\d)$/.exec(cmd))) { var id = c.idsOf(st.sel), ds = c.dirsOf(st.sel); if (id.length) meta(id, 'label', m[1]); if (ds.length) c.post({ action: 'dir_set', field: 'color', value: m[1], dirs: JSON.stringify(ds) }).then(refresh); return true; }
    if ((m = /^st-(\w*)$/.exec(cmd))) { meta(c.idsOf(st.sel), 'state', m[1]); return true; }
    if (cmd === 'pin' || cmd === 'unpin') { c.post({ action: 'dir_set', field: 'pin', value: cmd === 'pin' ? 1 : 0, dirs: JSON.stringify(c.dirsOf(st.sel)) }).then(refresh); return true; }
    if (cmd === 'renm') { renameMany(); return true; } if (cmd === 'opt') { optimize(); return true; } if (cmd === 'report') { report(); return true; } if (cmd === 'filter') { filterDlg(); return true; } if (cmd === 'rep') { var f = one(); if (f) replace(f); return true; }
    if (cmd === 'post') { var fs = c.selFiles().filter(function (y) { return y.kind === 'image' || y.kind === 'video'; }); if (!fs.length) c.toast(X.postNo, 'err'); else if (fs.length > 10) c.toast(X.post10, 'err'); else location.href = X.lib + (X.lib.indexOf('?') < 0 ? '?' : '&') + 'lib=' + fs.map(function (y) { return y.id; }).join(','); return true; }
    return false;
  }
  function itemMenu(m) {
    if (!M.canEdit || pk) return; var fs = c.selFiles(), n = st.sel.length, dirs = c.dirsOf(st.sel), at = m.map(function (x) { return x[0]; }).indexOf('star'); if (at < 0) at = m.map(function (x) { return x[0]; }).indexOf('cname'); var add = [], cur = fs.length === 1 && n === 1 ? fs[0] : null, dc = dirs.length === 1 && n === 1 ? (st.dirx.c || {})[dirs[0]] || 0 : null;
    if (fs.length && !dirs.length) { if (fs.some(function (y) { return y.kind === 'image' || y.kind === 'video'; })) add.push(['post', X.post]); add.push(['state', X.state, '', false, false, keys(X.states).filter(function (k) { return k !== 'ok' || M.canLock; }).map(function (k) { return ['st-' + k, (cur && cur.state === k ? '✓ ' : '') + X.states[k]]; })]); }
    add.push(['label', dirs.length && !fs.length ? X.color : X.label, '', false, false, X.labels.map(function (l, i) { return ['lb-' + i, ((cur ? cur.label : dc) === i ? '✓ ' : '') + l]; })]); if (dirs.length && !fs.length) add.push((st.dirx.pin || []).indexOf(dirs[0]) >= 0 ? ['unpin', X.unpin] : ['pin', X.pin]);
    [].splice.apply(m, [at + 1, 0].concat(add));
    var r = m.map(function (x) { return x[0]; }).indexOf('rename'); if (n > 1 && fs.length > 1 && r >= 0) m.splice(r, 1, ['renm', X.renMany]); if (cur) m.splice(r + 1, 0, ['rep', X.replace, '', false, !!c.lockOf(st.sel[0])]);
    if (fs.some(function (y) { return /^image\/(jpeg|png|webp)$/.test(y.mime); })) { var im = m.filter(function (x) { return x[0] === 'imgs'; })[0]; if (im) im[5] = im[5].concat([['opt', X.opt]]); else m.splice(1, 0, ['opt', X.opt]); }
  }
  function blankMenu(m) { if (st.loc.t === 'trash') return; m.push(['filter', X.filter]); if (!pk) m.push(['report', X.report]); }

  c.win.addEventListener('click', function (e) {
    var b = e.target.closest('[data-px]'); if (!b) return; var k = b.dataset.px, f = one();
    if (k === 'filter') return filterDlg(); if (k === 'clear') return setX({}); if (k === 'rnav') return setX({ rights: 'soon' }, '', { t: 'every', f: '' }); if (k === 'smart') { var s = st.smart[+b.dataset.i]; return s && setX(Object.assign({}, s.x), s.q, { t: 'every', f: '' }); }
    if (!f) return; if (k === 'lb') return meta([f.id], 'label', b.dataset.v); if (k === 'rx') return meta([f.id], 'rights', ''); if (k === 'vers' || k === 'hist') return more(b, k); if (k === 'rep') return replace(f);
    if (k === 'vback') c.ask(X.versQ, false).then(function (y) { if (y) c.post({ action: 'ver_back', id: f.id, ver: b.dataset.v }).then(function (j) { if (j.ok) c.toast(X.versOk, 'ok'); refresh(); }); });
  });
  c.win.addEventListener('contextmenu', function (e) { var b = e.target.closest('[data-px="smart"]'); if (!b) return; e.preventDefault(); e.stopPropagation(); var s = st.smart[+b.dataset.i]; if (s && (s.mine || M.canLock)) c.menu(e.clientX, e.clientY, [['sdel:' + s.id, X.delS, '', true]]); }, true);
  c.win.addEventListener('change', function (e) { var i = e.target.closest('[data-pm]'), f = one(); if (!i || !f) return; meta([f.id], i.dataset.pm, i.value, i.dataset.pm === 'note' ? X.noteOk : ''); });
  c.win.addEventListener('keydown', function (e) { if (e.target.closest('textarea[data-pm]')) e.stopPropagation(); }, true);
  function sdel(id) { var s = st.smart.filter(function (y) { return y.id === id; })[0]; if (s) c.ask(fmt(X.smartDel, s.n)).then(function (y) { if (y) c.post({ action: 'smart_del', sid: id }).then(function () { refresh(); }); }); }

  return { has: has, marks: marks, dirIc: dirIc, filterBtn: filterBtn, nav: nav, pane: pane, paneOn: paneOn, clash: clash, itemMenu: itemMenu, blankMenu: blankMenu,
    run: function (cmd) { if (cmd.indexOf('sdel:') === 0) { sdel(cmd.slice(5)); return true; } return run(cmd); },
    meta: function (j) { st.dirx = j.dirx || st.dirx; if (Array.isArray(st.dirx.c)) st.dirx.c = {}; st.smart = j.smart || []; st.rightsN = j.rightsN || 0; st.lockWhy = j.lockWhy || {}; },
    qs: function () { return has() ? '&x=' + encodeURIComponent(JSON.stringify(st.x)) : ''; },
    why: function (n) { return c.askText(fmt(X.whyT, n), '', S.lock, X.whyP); },
    old: function (l) { var b = l.filter(function (f) { return expired(f) || f.state === 'old'; }); return b.length ? c.ask(fmt(X.pickW, b.slice(0, 3).map(function (f) { return f.name; }).join('، ')), false) : Promise.resolve(true); } };
};
