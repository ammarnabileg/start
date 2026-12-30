/* OneDrive داخل المكتبة: مستكشف لملفات العضو من حسابه، بالرفع والمجلدات والنقل والنسخ والتسمية والحذف وتعديل الصور.
   c: أدوات media.js. لا يُحفظ شيء من هذه الملفات في المنصة إلا ما يضيفه العضو إلى المكتبة */
window.MediaOD = function (el, c) {
  var M = c.M, S = c.S, O = M.od, X = O.x, esc = c.esc, fmt = c.fmt, uic = c.uic, size = c.size;
  var items = [], sel = [], path = [], skip = '', q = '', seq = 0, anchor = null, clip = null, dead = false, tm = null, hid = 0, em = '', view = c.store.get('odv', 'grid'), sort = c.store.get('ods', ['name', 1]);
  var queue = [], active = 0, box = null, clash = [], upN = 0, upIn = null, drag = null, working = false;
  var cur = function () { return (path[path.length - 1] || {}).i || ''; }, by = function (i) { return items.filter(function (x) { return x.i === i; })[0]; }, picked = function () { return sel.map(by).filter(Boolean); };
  var nI = function (n) { return c.cnt(n, 'nI'); }, isImg = function (x) { return /^image\/(jpeg|png|webp|gif)$/.test(x.m) && x.s <= O.mx; }, office = function (x) { return /\.(docx?|xlsx?|pptx?)$/i.test(x.n); };
  var libOk = function (x) { return !x.d && x.s <= O.mx && /\.(jpe?g|png|gif|webp|mp4|mov|webm|pdf|txt|csv|docx|xlsx|pptx|zip|mp3)$/i.test(x.n); };
  function url(p) { var u = new URL(O.u, location.href); for (var k in p) if (p[k]) u.searchParams.set(k, p[k]); return u; }
  function api(a, p) { var d = new FormData(); d.append('action', a); d.append('_csrf', M.csrf); for (var k in p || {}) d.append(k, p[k]); return fetch(O.u, { method: 'POST', body: d, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-WS-ID': M.wid } }).then(function (r) { return r.json(); }).catch(function () { return { error: S.err, again: true }; }); }
  function act(a, p) { return api(a, p).then(function (j) { if (dead) return j; if (j.off) c.intro(j.error); else if (!j.ok) { if (j.ro) { O.rw = false; bar(); } c.toast(j.error || S.err, 'err'); } return j; }); }
  function need() { if (O.rw) return true; c.toast(X.ro, 'err'); return false; }

  /* ---------- الهيكل ---------- */
  el.innerHTML = '<div class="ox-bar"></div><p class="ox-ro" hidden><span></span><button type="button" class="btn-primary !py-1 text-xs"></button></p><div class="ox-l" tabindex="0" role="listbox" aria-multiselectable="true" aria-label="OneDrive"></div><div class="ox-drop" hidden></div><div class="ox-f"></div><input type="file" multiple hidden data-fi><input type="file" multiple webkitdirectory hidden data-di>';
  var B = el.querySelector('.ox-bar'), L = el.querySelector('.ox-l'), F = el.querySelector('.ox-f'), R = el.querySelector('.ox-ro'), D = el.querySelector('.ox-drop'); D.textContent = X.drop; R.firstChild.textContent = X.ro; R.lastChild.textContent = X.rwOn;
  var ib = function (k, i, t, cls) { return '<button type="button" data-o="' + k + '" class="ox-b ' + (cls || '') + '" title="' + esc(t) + '" aria-label="' + esc(t) + '">' + uic(i, 'w-4 h-4') + (cls === 'pri' ? '<span>' + esc(t) + '</span>' : '') + '</button>'; };
  function bar() {
    R.hidden = !!O.rw; var had = B.contains(document.activeElement) && document.activeElement.name === 'oq', v = had ? document.activeElement.value : q;
    B.innerHTML = '<nav class="ox-p" aria-label="OneDrive">' + (q ? '' : [{ n: 'OneDrive' }].concat(path).map(function (x, i) { return '<button type="button" data-c="' + i + '"' + (i === path.length ? ' aria-current="page"' : '') + '>' + c.bdi(x.n) + '</button>'; }).join('<i aria-hidden="true">/</i>')) + '</nav><input type="search" name="oq" class="input" maxlength="80" dir="auto" placeholder="' + esc(O.find) + '" aria-label="' + esc(O.find) + '" value="' + esc(v) + '">'
      + (O.rw ? ib('od-newf', 'folder', S.newFolder) + ib('od-upl', 'upload', S.upload, 'pri') : '') + ib('od-ref', 'refresh', S.refresh) + ib('od-vw', view === 'grid' ? 'list' : 'grid', view === 'grid' ? S.vList : S.vIcons);
    if (had) { var i = B.querySelector('input'); i.focus(); i.setSelectionRange(v.length, v.length); }
  }
  function foot() {
    var p = picked(), n = p.length, f = p.filter(function (x) { return !x.d; }).length, b = function (k, t, dis) { return '<button type="button" class="btn-ghost !py-1.5 text-xs" data-o="' + k + '"' + (dis ? ' disabled' : '') + '>' + esc(t) + '</button>'; };
    F.innerHTML = n ? '<b>' + esc(fmt(X.n, n)) + '</b>' + (M.canEdit && f ? '<button type="button" class="btn-primary !py-1.5 text-xs" data-o="od-tolib">' + esc(X.toLib) + '</button>' : '') + (n === 1 && f ? b('od-dl', S.download) : '') + (O.rw ? b('od-rename', S.rename, n > 1) + b('od-move', S.move) + b('od-del', S.del) : '') + b('od-clr', X.clr) : '<bdi dir="ltr">' + esc(em) + '</bdi>' + b('od-un', O.off);
  }
  function icon(x) { return x.d ? c.folder : uic(/^image\//.test(x.m) ? 'image' : /^video\//.test(x.m) ? 'film' : 'file', 'w-8 h-8'); }
  function sorted() { var k = sort[0], d = sort[1]; items.sort(function (a, b) { return (b.d - a.d) || (k === 'name' ? a.n.localeCompare(b.n, undefined, { numeric: true }) : a[k === 'date' ? 'ts' : 's'] - b[k === 'date' ? 'ts' : 's']) * d; }); }
  function draw() {
    sorted(); L.className = 'ox-l ' + view; if (sel.some(function (i) { return !by(i); })) sel = sel.filter(by);
    L.innerHTML = items.map(function (x) { var cut = clip && clip.cut && clip.ids.indexOf(x.i) >= 0; return '<div class="ox-i' + (cut ? ' cut' : '') + '" role="option" data-i="' + esc(x.i) + '" draggable="' + !!O.rw + '" aria-selected="' + (sel.indexOf(x.i) >= 0) + '" aria-label="' + esc(x.n) + '"><span class="ox-t' + (x.d ? ' dir' : '') + '">' + (x.h ? '<img src="' + esc(x.h) + '" alt="" loading="lazy" referrerpolicy="no-referrer" draggable="false">' : icon(x)) + '</span><i class="ox-c" aria-hidden="true"></i><b>' + c.bdi(x.n) + '</b><small>' + (x.d ? esc(nI(x.c)) : '<bdi dir="ltr">' + size(x.s) + '</bdi>') + '</small><small class="dt"><bdi>' + esc(x.t) + '</bdi></small></div>'; }).join('')
      + (hid ? '<p class="ox-h">' + esc(fmt(O.hid, hid)) + '</p>' : '') + (skip ? '<button type="button" class="btn-ghost ox-m" data-o="od-more">' + esc(S.stkMore) + '</button>' : '') + (items.length ? '' : '<div class="ds-state"><div class="ds-state-ico">' + uic(q ? 'search' : 'cloud', 'w-7 h-7') + '</div><div class="ds-state-text">' + esc(q ? O.nof : O.rw ? X.empty : O.none) + '</div></div>');
    [].forEach.call(L.querySelectorAll('img'), function (g) { g.onerror = function () { var i = by(g.closest('[data-i]').dataset.i); if (i) { i.h = ''; g.parentNode.innerHTML = icon(i); } }; }); foot();
  }
  function paint() { [].forEach.call(L.querySelectorAll('[data-i]'), function (n) { n.setAttribute('aria-selected', String(sel.indexOf(n.dataset.i) >= 0)); }); foot(); }
  function load(more) {
    var my = ++seq; if (!more) { skip = ''; bar(); L.innerHTML = '<div class="mi-sk"></div><div class="mi-sk"></div><div class="mi-sk"></div>'; }
    return fetch(url({ ajax: 'list', id: q ? '' : cur(), q: q, skip: more ? skip : '', th: '1' }), { headers: { Accept: 'application/json' }, cache: 'no-store' }).then(function (r) { return r.json(); }).catch(function () { return { error: S.err }; }).then(function (j) {
      if (my !== seq || dead) return; if (j.off) return c.intro(j.error);
      if (!j.ok) { if (more) { draw(); return c.toast(j.error || S.err, 'err'); } items = []; L.innerHTML = '<div class="ds-state"><div class="ds-state-text">' + esc(j.error || S.err) + '</div><button type="button" class="btn-ghost" data-o="od-ref">' + esc(S.retry) + '</button></div>'; return foot(); }
      em = j.em || ''; if (O.rw !== !!j.rw) { O.rw = !!j.rw; bar(); } skip = j.skip; hid = (more ? hid : 0) + (j.hid || 0); items = more ? items.concat(j.items.filter(function (x) { return !by(x.i); })) : j.items; draw();
    });
  }
  function go(p) { path = p; q = ''; sel = []; anchor = null; L.focus({ preventScroll: true }); return load(); }

  /* ---------- النقل والنسخ والحذف ---------- */
  function many(a, ids, to) { // دفعات من 10. يعيد ما تم
    var ok = [], bad = [], l = ids.slice(); working = true;
    return (function next() { if (!l.length) return Promise.resolve(); return api(a, { ids: JSON.stringify(l.splice(0, 10)), to: to || '' }).then(function (j) { if (j.off) { c.intro(j.error); l = []; return; } if (!j.ok) { bad.push(j.error || S.err); l = []; return; } ok = ok.concat(j.done); bad = bad.concat(j.bad.map(function (b) { return b.e; })); return next(); }); })().then(function () { working = false; if (bad.length && !dead) c.toast(ok.length ? fmt(X.partly, bad[0]) : bad[0], 'err'); return ok; });
  }
  function moveTo(ids, to, src) { var from = src !== undefined ? src : q ? null : cur(); ids = ids.filter(function (i) { return i !== to; }); if (!ids.length || from === to || !need()) return; many('move', ids, to).then(function (ok) { sel = []; load(); if (!ok.length) return; var t = fmt(X.moved, nI(ok.length)); if (from == null) c.toast(t, 'ok'); else c.undoToast(t, function () { many('move', ok, from).then(function () { load(); }); }); }); }
  function copyTo(ids, to) { if (need()) many('copy', ids, to).then(function (ok) { if (ok.length) { c.toast(fmt(X.copied, nI(ok.length)), 'ok'); setTimeout(function () { if (!dead && !active) load(); }, 2500); } }); }
  function del() { var l = sel.slice(); if (!l.length || !need()) return; c.ask(fmt(X.delQ, nI(l.length))).then(function (y) { if (y) many('delete', l).then(function (ok) { sel = []; load(); if (ok.length) c.toast(fmt(X.deleted, nI(ok.length)), 'ok'); }); }); }
  function rename() { var x = picked()[0]; if (!x || sel.length > 1 || !need()) return; c.askText(S.rename, x.n, S.rename, ' ').then(function (v) { if (!v || v === x.n) return; var e = x.d ? '' : (/\.[a-z0-9]{1,8}$/i.exec(x.n) || [''])[0]; if (e && v.slice(-e.length).toLowerCase() !== e.toLowerCase()) v += e; var o = x.n; act('rename', { id: x.i, name: v }).then(function (j) { if (!j.ok) return; load(); c.undoToast(X.renamed, function () { act('rename', { id: x.i, name: o }).then(function () { load(); }); }); }); }); }
  function mkdir() { if (!need()) return; if (q) { q = ''; load(); } var at = cur(); c.askText(S.newFolder, '', S.create, ' ').then(function (v) { if (v) act('mkdir', { 'in': at, name: v }).then(function (j) { if (j.ok) { c.toast(X.made, 'ok'); sel = [j.id]; load(); } }); }); }
  function paste() {
    if (!need()) return; if (q) return; var lib = c.libClip(); if (clip) { var k = clip; if (k.cut) { clip = null; moveTo(k.ids, cur(), k.from); } else copyTo(k.ids, cur()); return; } if (lib.length) window.MediaOD.send(c, lib, cur()).then(function () { if (!dead) load(); });
  }
  function mark(cut) { if (!sel.length || (cut && !need())) return; clip = { ids: sel.slice(), cut: cut, from: q ? null : cur() }; draw(); c.toast(fmt(X.n, sel.length), 'ok'); }
  function pickDir() {
    var ids = sel.slice(); if (!ids.length || !need()) return; var p = [], my = 0, d = document.createElement('dialog'); d.className = 'wsx-dlg mxp'; d.setAttribute('aria-label', X.pickD);
    d.innerHTML = '<div class="mxp-h"><b>' + esc(X.pickD) + '</b><button type="button" class="x" aria-label="' + esc(S.closeL) + '">✕</button></div><div class="mxp-b"><nav class="ox-p"></nav><div class="ox-dl"></div></div><div class="mxp-ft"><button type="button" class="btn-primary" data-g="move">' + esc(X.here) + '</button><button type="button" class="btn-ghost" data-g="copy">' + esc(X.copyH) + '</button></div>';
    var at = function () { return (p[p.length - 1] || {}).i || ''; };
    function ls() { var m = ++my, bx = d.querySelector('.ox-dl'), o = [], i = 0; d.querySelector('.ox-p').innerHTML = [{ n: 'OneDrive' }].concat(p).map(function (x, i) { return '<button type="button" data-c="' + i + '">' + c.bdi(x.n) + '</button>'; }).join('<i aria-hidden="true">/</i>'); d.querySelector('[data-g=move]').disabled = !q && at() === cur(); bx.innerHTML = '<div class="mi-sk"></div>';
      (function nx(sk) { return fetch(url({ ajax: 'list', id: at(), skip: sk }), { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) { if (m !== my) return; if (!j.ok) throw new Error(j.error); o = o.concat(j.items.filter(function (x) { return x.d && ids.indexOf(x.i) < 0; })); if (j.skip && ++i < 10) return nx(j.skip); bx.innerHTML = o.map(function (x) { return '<button type="button" data-n="' + esc(x.i) + '" data-t="' + esc(x.n) + '"><span class="ox-t dir">' + c.folder + '</span>' + c.bdi(x.n) + '</button>'; }).join('') || '<p class="mxp-n">' + esc(X.noD) + '</p>'; }); })('').catch(function (e) { if (m === my) bx.innerHTML = '<p class="mxp-n" role="alert">' + esc(e instanceof TypeError || !e.message ? S.err : e.message) + '</p>'; }); }
    d.onclick = function (e) { var a = e.target.closest('[data-c]'), n = e.target.closest('[data-n]'), g = e.target.closest('[data-g]'); if (e.target.closest('.x')) d.close(); else if (a) { p = p.slice(0, +a.dataset.c); ls(); } else if (n) { p.push({ i: n.dataset.n, n: n.dataset.t }); ls(); } else if (g) { d.close(); (g.dataset.g === 'move' ? moveTo : copyTo)(ids, at()); } };
    d.addEventListener('keydown', function (e) { e.stopPropagation(); }); d.addEventListener('close', function () { d.remove(); L.focus(); }); c.layer().appendChild(d); d.showModal(); ls();
  }

  /* ---------- الرفع ---------- */
  function upload(list, how, at) { // list: ملفات في المجلد المفتوح، أو [ملف, معرف المجلد]
    if (!need()) return; list = [].slice.call(list); if (!list.length) return; if (q) { q = ''; load(); } var here = at == null ? cur() : at; upIn = here;
    list.forEach(function (f) { var j = f.file ? f : Array.isArray(f) ? { file: f[0], to: f[1] } : { file: f, to: here }; j.how = how || j.how || 'fail'; row(j); }); pump();
  }
  function row(j) {
    if (!box) { box = document.createElement('div'); box.className = 'mx-q-panel border-t border-ink-200 bg-white max-h-44 overflow-y-auto'; c.prog.appendChild(box); }
    var r = j.row = document.createElement('div'); r.className = 'ox-up'; r.innerHTML = '<b>' + c.bdi(j.file.name) + ' · <bdi dir="ltr">' + size(j.file.size) + '</bdi></b><span class="bw"><i></i></span><span class="pc" role="status">0%</span><button type="button" aria-label="' + esc(S.cancel) + '">✕</button>';
    r.querySelector('button').onclick = function () { j.stop = true; if (j.x) j.x.abort(); var i = queue.indexOf(j); if (i >= 0) { queue.splice(i, 1); end(j, S.canceled, false, true); } }; box.appendChild(r); queue.push(j);
  }
  function end(j, msg, ok, idle) {
    if (j.end) return; j.end = true; if (!idle) active--; if (j.row) { j.row.querySelector('.pc').textContent = msg; j.row.classList.add(ok ? 'ok' : 'bad'); if (!ok) j.row.setAttribute('role', 'alert'); var b = j.row.querySelector('button'); if (b) b.remove(); var r = j.row; setTimeout(function () { r.remove(); if (box && !box.children.length) { box.remove(); box = null; } }, ok ? 1500 : 12000); }
    if (ok) upN++; pump(); if (active || queue.length) return;
    var n = upN, cl = clash; upN = 0; clash = []; if (n) c.toast(fmt(X.upd, c.cnt(n, 'nF')), 'ok'); if (cl.length) askClash(cl); if (dead) return; if (n && upIn === cur() && !q) load(); if (!cl.length) c.left();
  }
  function askClash(l) {
    var d = document.createElement('dialog'); d.className = 'wsx-dlg mxp'; d.setAttribute('aria-label', X.clash);
    d.innerHTML = '<div class="mxp-h"><b>' + esc(X.clash) + '</b></div><div class="mxp-b"><p>' + esc(fmt(X.clashN, c.cnt(l.length, 'nF'))) + '</p><ul class="mxp-pv">' + l.slice(0, 4).map(function (j) { return '<li>' + c.bdi(j.file.name) + '</li>'; }).join('') + (l.length > 4 ? '<li>…</li>' : '') + '</ul><div class="mxp-cl"><button type="button" data-h="replace"><b>' + esc(S.x.clR) + '</b><small>' + esc(X.clashR) + '</small></button><button type="button" data-h="rename"><b>' + esc(S.x.clK) + '</b><small>' + esc(S.x.clKh) + '</small></button><button type="button" data-h=""><b>' + esc(S.x.clS) + '</b></button></div></div>';
    var h = ''; d.onclick = function (e) { var b = e.target.closest('[data-h]'); if (b) { h = b.dataset.h; d.close(); } }; d.addEventListener('keydown', function (e) { e.stopPropagation(); }); d.addEventListener('close', function () { d.remove(); if (h) upload(l.map(function (j) { return { file: j.file, to: j.to }; }), h, upIn); else c.left(); }); c.layer().appendChild(d); d.showModal();
  }
  function pump() { while (active < 2 && queue.length) { active++; send(queue.shift()); } }
  function send(j) {
    var f = j.file, pc = function (p) { j.row.querySelector('i').style.width = p + '%'; j.row.querySelector('.pc').textContent = p + '%'; };
    if (f.size > O.upMax) return end(j, fmt(S.tooBig.replace('%s: ', ''), size(f.size), size(O.upMax)), false);
    var fail = function (r) { if (r.dup && j.how === 'fail') { clash.push(j); j.row.remove(); j.row = null; return end(j, '', false); } if (r.off) c.intro(r.error); end(j, r.error || S.err, false); };
    api('up', { 'in': j.to, name: f.name, size: f.size, how: j.how, id: j.id || '' }).then(function (r) {
      if (!r.ok) return fail(r); var at = 0, tries = 0;
      (function part() {
        if (j.stop) { api('stop', { tok: r.tok }); return end(j, S.canceled, false); }
        var b = f.slice(at, at + O.part), fd = new FormData(), x = j.x = new XMLHttpRequest(); fd.append('_csrf', M.csrf); fd.append('action', 'part'); fd.append('tok', r.tok); fd.append('from', at); fd.append('b', b, 'b'); x.open('POST', O.u); x.setRequestHeader('X-WS-ID', M.wid); x.setRequestHeader('Accept', 'application/json');
        x.upload.onprogress = function (e) { if (e.lengthComputable) pc(Math.min(99, Math.round((at + b.size * e.loaded / e.total) / f.size * 100))); };
        x.onabort = function () { part(); }; var again = function (e) { if (++tries > 3) { api('stop', { tok: r.tok }); return fail(e); } setTimeout(part, tries * 1500); };
        x.onerror = function () { again({ error: S.err }); }; x.onload = function () { var q1 = {}; try { q1 = JSON.parse(x.responseText); } catch (e) { q1 = { error: S.err, again: x.status >= 500 }; } if (!q1.ok) return q1.again ? again(q1) : fail(q1); tries = 0; at += b.size; if (q1.done) { pc(100); end(j, '✓', true); } else part(); }; x.send(fd);
      })();
    });
  }
  function tree(list, dirs) { // مجلد كامل ببنيته: ننشئ المجلدات بالترتيب ثم نرفع
    if (!need()) return; var hide = function (p) { return p.split('/').some(function (x) { return x[0] === '.' || /^(thumbs\.db|desktop\.ini|__MACOSX)$/i.test(x); }); }, base = q ? '' : cur(), id = { '': base }, need1 = {};
    list = list.filter(function (x) { return !hide((x[1] ? x[1] + '/' : '') + x[0].name); }); list.map(function (x) { return x[1]; }).concat(dirs.filter(function (d) { return !hide(d); })).forEach(function (d) { d.split('/').reduce(function (a, s) { var p = a ? a + '/' + s : s; if (p) need1[p] = 1; return p; }, ''); });
    var l = Object.keys(need1).sort(function (a, b) { return a.split('/').length - b.split('/').length; }); working = true;
    (function nx(i) { if (i >= l.length) return Promise.resolve(true); var p = l[i], k = p.lastIndexOf('/'); return act('mkdir', { 'in': id[k < 0 ? '' : p.slice(0, k)], name: p.slice(k + 1), have: 1 }).then(function (j) { if (!j.ok) return false; id[p] = j.id; return nx(i + 1); }); })(0).then(function (ok) { working = false; if (dead) return; if (l.length && base === cur()) load(); if (ok && list.length) upload(list.map(function (x) { return [x[0], id[x[1]]]; }), 'fail', base); });
  }

  /* ---------- فتح وتعديل ---------- */
  function blob(x) { return fetch(url({ ajax: 'file', id: x.i }), { credentials: 'same-origin' }).then(function (r) { if (r.ok) return r.blob(); return r.json().then(function (j) { throw new Error(j.error || S.err); }); }).then(function (b) { return URL.createObjectURL(new Blob([b], { type: x.m })); }).catch(function (e) { c.toast(e instanceof TypeError || !e.message ? S.err : e.message, 'err'); return null; }); }
  function open(x) {
    if (x.d) return go(q ? [{ i: x.i, n: x.n }] : path.concat([{ i: x.i, n: x.n }]));
    if (!isImg(x)) { if (x.w) window.open(x.w, '_blank', 'noopener'); return; }
    var d = document.createElement('dialog'), o = null; d.className = 'wsx-dlg mxp ox-v'; d.setAttribute('aria-label', x.n); d.innerHTML = '<div class="mxp-h"><b>' + c.bdi(x.n) + '</b><button type="button" class="x" aria-label="' + esc(S.closeL) + '">✕</button></div><div class="mxp-b"><div class="mi-sk"></div></div><div class="mxp-ft">' + (O.rw && x.m !== 'image/gif' ? '<button type="button" class="btn-primary" data-e="edit">' + esc(S.edit) + '</button><button type="button" class="btn-ghost" data-e="crop">' + esc(S.crop) + '</button>' : '') + '<button type="button" class="btn-ghost" data-e="dl">' + esc(S.download) + '</button></div>';
    d.onclick = function (e) { var b = e.target.closest('[data-e]'); if (e.target.closest('.x')) return d.close(); if (b) { d.close(); if (b.dataset.e === 'dl') dl(x); else edit(x, b.dataset.e); } }; d.addEventListener('keydown', function (e) { e.stopPropagation(); }); d.addEventListener('close', function () { d.remove(); if (o) URL.revokeObjectURL(o); L.focus(); }); c.layer().appendChild(d); d.showModal();
    blob(x).then(function (u) { if (!u) return d.close(); o = u; d.querySelector('.mxp-b').innerHTML = '<img src="' + u + '" alt="' + esc(x.n) + '">'; });
  }
  function edit(x, how) { // النسخة المعدلة تُرفع بجانب الأصل في OneDrive
    if (!need()) return; var to = x.p || cur(); blob(x).then(function (u) { if (!u || dead) return; c[how === 'crop' ? 'cropper' : 'editor']({ id: 0, name: x.n, url: u, size: x.s, kind: 'image', done: function () { URL.revokeObjectURL(u); }, save: function (b, n) { return new Promise(function (res) { var f = new File([b], n, { type: b.type }); api('up', { 'in': to, name: n, size: f.size, how: 'rename' }).then(function (r) { if (!r.ok) return res(r); var at = 0; (function part() { var p = f.slice(at, at + O.part), fd = { tok: r.tok, from: at, b: p }; api('part', fd).then(function (j) { if (!j.ok) return res(j); at += p.size; if (!j.done) return part(); res({ ok: true, item: { id: 0 }, msg: X.saved }); if (!dead) load(); }); })(); }); }); } }); }); }
  function dl(x) { location.href = url({ ajax: 'dl', id: x.i }); }
  function toLib() {
    var p = picked(), l = p.filter(libOk), got = 0, bad = ''; if (working) return; if (!l.length) return c.toast(p.some(function (x) { return !x.d && x.s > O.mx; }) ? X.bigL : O.typ, 'err'); if (l.length > 20) return c.toast(O.max, 'err'); working = true;
    l.reduce(function (a, x, i) { return a.then(function () { F.innerHTML = '<b role="status">' + esc(O.dl.replace('%1$s', i + 1).replace('%2$s', l.length)) + '</b>'; return api('add', { id: x.i }).then(function (j) { if (j.ok) got++; else bad = x.n + ': ' + (j.error || S.err); }); }); }, Promise.resolve()).then(function () { working = false; c.stale(); if (got) c.toast(fmt(O.added, got), 'ok'); if (bad) c.toast(bad, 'err'); if (!dead) { sel = []; paint(); } c.left(); });
  }
  function rwOn(b) { b.disabled = true; c.conn(false, function () { load().then(function () { b.disabled = false; if (O.rw) { draw(); c.toast(X.rwOk, 'ok'); } }); }, function (m) { b.disabled = false; c.toast(m, 'err'); }, function (m) { b.disabled = false; c.toast(m, 'ok'); }); }
  function off() { if (busy()) return c.toast(X.busy, 'err'); fxAsk(O.offq, { ok: O.off, danger: true }).then(function (y) { if (y) api('off').then(function (j) { if (j.ok) { O.rw = false; c.intro(); } else c.toast(j.error || S.err, 'err'); }); }); }

  function run(cmd) {
    var k = cmd.slice(3), x = picked()[0]; if (k === 'open') return x && open(x); if (k === 'web') return x && x.w && window.open(x.w, '_blank', 'noopener'); if (k === 'dl') return x && dl(x); if (k === 'edit' || k === 'crop') return x && edit(x, k); if (k === 'tolib') return toLib();
    if (k === 'cut') return mark(true); if (k === 'copy') return mark(false); if (k === 'paste') return paste(); if (k === 'move') return pickDir(); if (k === 'rename') return rename(); if (k === 'del') return del(); if (k === 'newf') return mkdir(); if (k === 'upl') return need() && el.querySelector('[data-fi]').click(); if (k === 'updir') return need() && el.querySelector('[data-di]').click();
    if (k === 'ref') return load(); if (k === 'more') return load(true); if (k === 'all') { sel = items.map(function (y) { return y.i; }); return paint(); } if (k === 'clr') { sel = []; return paint(); } if (k === 'un') return off(); if (k === 'vw') { view = view === 'grid' ? 'list' : 'grid'; c.store.set('odv', view); bar(); return draw(); }
    var m = /^s-(name|date|size)$/.exec(k); if (m) { sort = [m[1], sort[0] === m[1] ? -sort[1] : m[1] === 'name' ? 1 : -1]; c.store.set('ods', sort); draw(); }
  }
  function menuAt(x, y, it) {
    var m = [], p = picked(), o = p.length === 1 ? p[0] : null, w = O.rw;
    if (it) {
      if (o) { m.push(['od-open', S.open, 'Enter']); if (!o.d && office(o) && o.w) m.push(['od-web', X.edit]); else if (o.w) m.push(['od-web', X.open]); if (w && isImg(o) && o.m !== 'image/gif') m.push(['od-imgs', S.imgOps, '', false, false, [['od-crop', S.crop], ['od-edit', S.edit]]]); if (!o.d) m.push(['od-dl', S.download]); }
      if (M.canEdit && p.some(function (y1) { return !y1.d; })) m.push(['od-tolib', X.toLib]); m.push('-'); if (w) m.push(['od-cut', S.cut, 'Ctrl+X']); if (w) m.push(['od-copy', S.copy, 'Ctrl+C'], ['od-move', S.move], '-'); if (w && o) m.push(['od-rename', S.rename, 'F2']); if (w) m.push(['od-del', S.del, 'Del', true]);
    } else {
      if (w && !q) { m.push(['od-newf', S.newFolder], ['od-upl', S.upload], ['od-updir', S.upDir]); if (clip) m.push(['od-paste', fmt(S.pasteN, nI(clip.ids.length)), 'Ctrl+V']); else if (c.libClip().length) m.push(['od-paste', X.pasteL, 'Ctrl+V']); m.push('-'); }
      m.push(['od-vw', view === 'grid' ? S.vList : S.vIcons], ['od-sort', S.sortBy, '', false, false, [['od-s-name', S.name], ['od-s-date', S.date], ['od-s-size', S.size]].map(function (z) { return [z[0], (z[0].slice(5) === sort[0] ? (sort[1] > 0 ? '↑ ' : '↓ ') : '') + z[1]]; })], ['od-all', S.selAll, 'Ctrl+A'], ['od-ref', S.refresh, 'F5'], '-', ['od-un', O.off]);
    } c.menu(x, y, m);
  }

  /* ---------- الماوس ولوحة المفاتيح والسحب ---------- */
  function pick(i, e) { var a = items.map(function (x) { return x.i; }); if (e.shiftKey && anchor) { var s = a.indexOf(anchor), t = a.indexOf(i); sel = a.slice(Math.min(s, t), Math.max(s, t) + 1); return paint(); } if (e.ctrlKey || e.metaKey || e.tick) { var k = sel.indexOf(i); if (k >= 0) sel.splice(k, 1); else sel.push(i); } else sel = [i]; anchor = i; paint(); }
  var touch = window.matchMedia && matchMedia('(pointer:coarse)').matches;
  el.addEventListener('click', function (e) {
    var o = e.target.closest('[data-o]'), cr = e.target.closest('[data-c]'), it = e.target.closest('[data-i]'); if (o) return run(o.dataset.o); if (cr) return go(path.slice(0, +cr.dataset.c)); if (R.contains(e.target) && e.target.tagName === 'BUTTON') return rwOn(e.target);
    if (it) { if (e.target.closest('.ox-c')) return pick(it.dataset.i, { tick: true }); if (touch) return sel.length ? pick(it.dataset.i, { tick: true }) : open(by(it.dataset.i)); return pick(it.dataset.i, e); } if (e.target === L) { sel = []; paint(); }
  });
  L.addEventListener('dblclick', function (e) { var it = e.target.closest('[data-i]'); if (it && !touch && !e.target.closest('.ox-c')) open(by(it.dataset.i)); });
  L.addEventListener('contextmenu', function (e) { e.preventDefault(); e.stopPropagation(); var it = e.target.closest('[data-i]'); if (it && sel.indexOf(it.dataset.i) < 0) { sel = [it.dataset.i]; anchor = it.dataset.i; paint(); } menuAt(e.clientX, e.clientY, !!it); });
  el.addEventListener('input', function (e) { if (e.target.name === 'oq') { clearTimeout(tm); var v = e.target.value.trim(); tm = setTimeout(function () { if (v !== q) { q = v; sel = []; load(); } }, 400); } });
  el.addEventListener('change', function (e) { if (e.target.matches('[data-fi]')) { upload(e.target.files); e.target.value = ''; } if (e.target.matches('[data-di]')) { tree([].map.call(e.target.files, function (f) { var p = f.webkitRelativePath || ''; return [f, p.slice(0, Math.max(0, p.lastIndexOf('/')))]; }), []); e.target.value = ''; } });
  el.addEventListener('keydown', function (e) {
    e.stopPropagation(); if (e.target !== L) return; var k = e.key, m = e.ctrlKey || e.metaKey, l = (e.code || '').replace('Key', ''), hit = true, a = items.map(function (x) { return x.i; }), i = a.indexOf(sel[sel.length - 1]);
    if (m && l === 'A') run('od-all'); else if (m && l === 'C') mark(false); else if (m && l === 'X') mark(true); else if (m && l === 'V') paste(); else if (m && l === 'Z') c.undo(); else if (k === 'F2') rename(); else if (k === 'Delete') del(); else if (k === 'F5') load(); else if (k === 'Enter') run('od-open'); else if (k === 'Backspace' && path.length) go(path.slice(0, -1)); else if (k === 'Escape' && sel.length) run('od-clr');
    else if (/^Arrow|^Home$|^End$/.test(k) && a.length) { var n0 = L.querySelector('[data-i]'), per = view === 'grid' ? Math.max(1, Math.floor(L.clientWidth / (n0.offsetWidth + 8))) : 1, f = c.rtl() ? 'ArrowLeft' : 'ArrowRight', t = k === 'Home' ? 0 : k === 'End' ? a.length - 1 : i < 0 ? 0 : i + (k === 'ArrowDown' ? per : k === 'ArrowUp' ? -per : k === f ? 1 : -1); t = Math.max(0, Math.min(a.length - 1, t)); pick(a[t], { shiftKey: e.shiftKey }); L.querySelectorAll('[data-i]')[t].scrollIntoView({ block: 'nearest' }); }
    else hit = false; if (hit) e.preventDefault();
  });
  var types = function (e, t) { return [].indexOf.call(e.dataTransfer.types || [], t) >= 0; }, over = null, spring = null;
  function hot(n) { if (over === n) return; if (over) over.classList.remove('hot'); clearTimeout(spring); over = n; if (n) { n.classList.add('hot'); spring = setTimeout(function () { if (over === n && n.isConnected) { if (n.dataset.c) go(path.slice(0, +n.dataset.c)); else { var x = by(n.dataset.i); if (x) go(path.concat([{ i: x.i, n: x.n }])); } over = null; } }, 1100); } }
  function target(e) { var i = e.target.closest('[data-i]'), cr = e.target.closest('[data-c]'); if (cr) return cr; var x = i && by(i.dataset.i); return x && x.d && !(drag && drag.indexOf(x.i) >= 0) ? i : null; }
  var idOf = function (n) { return n.dataset.i || (path[+n.dataset.c - 1] || {}).i || ''; };
  L.addEventListener('dragstart', function (e) { var it = e.target.closest('[data-i]'); if (!it || !O.rw) return; if (sel.indexOf(it.dataset.i) < 0) { sel = [it.dataset.i]; paint(); } drag = sel.slice(); e.dataTransfer.setData('text/x-od', '1'); e.dataTransfer.effectAllowed = 'copyMove'; });
  el.addEventListener('dragover', function (e) { var fl = types(e, 'Files'), lib = types(e, 'text/x-media'); if (!O.rw || !(fl || lib || (drag && types(e, 'text/x-od')))) return; e.preventDefault(); e.stopPropagation(); hot(target(e)); D.hidden = !fl || !!over; e.dataTransfer.dropEffect = drag && !(e.ctrlKey || e.altKey) ? 'move' : 'copy'; });
  el.addEventListener('dragleave', function (e) { if (!el.contains(e.relatedTarget)) { D.hidden = true; hot(null); } });
  el.addEventListener('dragend', function () { drag = null; hot(null); });
  el.addEventListener('drop', function (e) {
    if (!types(e, 'Files') && !types(e, 'text/x-od')) return; e.preventDefault(); e.stopPropagation(); D.hidden = true; var t = target(e), to = t ? idOf(t) : cur(), dr = drag; hot(null); drag = null;
    if (types(e, 'text/x-od')) { if (dr) (e.ctrlKey || e.altKey ? copyTo : moveTo)(dr, to); return; } var en = [].map.call(e.dataTransfer.items || [], function (i) { return i.webkitGetAsEntry && i.webkitGetAsEntry(); }).filter(Boolean), fs = [].slice.call(e.dataTransfer.files);
    if (en.some(function (x) { return x.isDirectory; })) c.walk(en).then(function (r) { tree(r[0], r[1]); }); else upload(fs, '', to);
  });
  var busy = function () { return !!(active || queue.length || working); }; load();
  return { busy: busy, up: function () { return !!(active || queue.length); }, run: run, end: function () { dead = true; seq++; clearTimeout(tm); clearTimeout(spring); el.innerHTML = ''; } };
};
/* من المكتبة إلى OneDrive، ملفًا بعد آخر */
window.MediaOD.send = function (c, ids, to) {
  var X = c.M.od.x, S = c.S, n = 0, bad = '', t = document.createElement('div'); t.className = 'ox-up'; t.innerHTML = '<b role="status"></b>'; c.prog.appendChild(t);
  return ids.reduce(function (p, id, i) { return p.then(function () { if (bad === 'x') return; t.firstChild.textContent = X.sending.replace('%1$s', i + 1).replace('%2$s', ids.length); var d = new FormData(); d.append('action', 'lib'); d.append('_csrf', c.M.csrf); d.append('fid', id); d.append('in', to || ''); return fetch(c.M.od.u, { method: 'POST', body: d, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-WS-ID': c.M.wid } }).then(function (r) { return r.json(); }).catch(function () { return { error: S.err }; }).then(function (j) { if (j.ok) n++; else { bad = j.off || j.ro ? 'x' : j.error; c.toast(j.error || S.err, 'err'); } }); }); }, Promise.resolve()).then(function () { t.remove(); if (n) c.toast(fmtN(X.sent, c.cnt(n, 'nF')), 'ok'); });
  function fmtN(s, v) { return s.replace('%s', v); }
};
