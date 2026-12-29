/* قاعدة المعرفة: البحث داخل القسم، والاستيراد من Excel، ومقارنة النسخ، وقائمة الملفات */
(function () {
  var K = window.KB, root = document.getElementById('kb'), A = K && K.api; if (!root || !A) return;
  var esc = A.esc;
  function fold(s) { return String(s || '').toLowerCase().replace(/[\u064B-\u065F\u0670\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/\s+/g, ' ').trim(); }
  function el(tag, cls, txt) { var n = document.createElement(tag); if (cls) n.className = cls; if (txt != null) n.textContent = txt; return n; }
  function btn(cls, txt) { var b = el('button', cls, txt); b.type = 'button'; return b; }
  function fd(o) { var f = new FormData(); Object.keys(o).forEach(function (k) { f.append(k, o[k]); }); return f; }
  function dialog(title, wide) {
    var d = el('dialog', 'kb-hdlg' + (wide ? ' kb-wide' : '')), h = el('div', 'kb-hdlg-h'), t = el('b', '', title), x = btn('', '×'), id = 'kbd' + Date.now();
    t.id = id; d.setAttribute('aria-labelledby', id); x.setAttribute('aria-label', K.close); x.onclick = function () { d.close(); }; h.append(t, x); d.append(h);
    d.addEventListener('close', function () { d.remove(); }); document.body.appendChild(d); d.showModal(); return d;
  }
  function keyOf(sec) { return sec === 'faq' ? 'q' : sec === 'pos_offers' ? 'offer' : 'name'; }

  /* بحث داخل الخدمات والأسئلة */
  root.querySelectorAll('.kb-form[data-type="rows"]').forEach(function (form) {
    var host = form.querySelector('.kb-scopes') || form.querySelector('.kb-rows'); if (!host) return;
    var bar = el('div', 'kb-rtools'), q = el('input', 'input !mt-0 text-sm'), n = el('span', 'kb-rn'), sec = form.dataset.section;
    q.type = 'search'; q.maxLength = 100; q.placeholder = K.find; q.setAttribute('aria-label', K.find); n.setAttribute('role', 'status'); bar.append(q, n); host.before(bar);
    if (K.canEdit && (sec === 'services' || sec === 'faq')) { var b = btn('btn-ghost !text-xs border border-ink-200', K.pasteB); b.onclick = function () { (K.warm ? K.warm(form) : Promise.resolve()).then(function () { importBox(form); }).catch(function () {}); }; bar.append(b); }
    function run() {
      var w = fold(q.value).split(' ').filter(Boolean), c = 0;
      form.querySelectorAll('.kb-row').forEach(function (r) {
        var t = w.length ? fold([].map.call(r.querySelectorAll('[data-col]'), function (x) { return x.value; }).join(' ')) : '', ok = w.every(function (x) { return t.indexOf(x) > -1; });
        r.hidden = !ok; if (ok) c++;
      });
      form.querySelectorAll('.kb-scope').forEach(function (s) { s.hidden = !!w.length && !s.querySelector('.kb-row:not([hidden])'); });
      n.textContent = !w.length ? '' : c ? K.found.replace('%s', c.toLocaleString('en-US')) : K.noFound;
    }
    function size() { q.hidden = form.querySelectorAll('.kb-row').length < 8 && !q.value; }
    var tm; q.addEventListener('input', function (e) { e.stopPropagation(); clearTimeout(tm); tm = setTimeout(function () { (form.dataset.cold !== undefined && K.warm ? K.warm(form) : Promise.resolve()).then(run).catch(function () {}); }, 150); });
    q.addEventListener('change', function (e) { e.stopPropagation(); });
    q.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    form.addEventListener('click', function (e) { if (q.value && e.target.closest('.kb-add,.kb-sc-add')) { q.value = ''; run(); } }, true); // صف جديد لا يختفي وراء البحث
    form.addEventListener('kb:warm', function () { size(); run(); });
    new MutationObserver(size).observe(host, { childList: true, subtree: true }); if (form.dataset.cold === undefined) size();
  });

  /* لصق من Excel أو ملف: قراءة ثم معاينة ثم إضافة */
  function importBox(form) {
    var sec = form.dataset.section, cols = sec === 'faq' ? ['q', 'a'] : ['name', 'price', 'details', 'scope'], d = dialog(K.pasteT, true), body = el('div', 'kb-imp'); d.append(body);
    function first(text) {
      body.replaceChildren(); var p = el('p', 'kb-imp-h', K.pasteH.replace('%s', cols.map(function (c) { return K.colNames[c]; }).join('، '))), ta = el('textarea', 'input text-sm'), err = el('p', 'kb-imp-e'), row = el('div', 'kb-imp-b'), go = btn('btn-primary !text-sm', K.pasteGo), fl = btn('btn-ghost !text-sm border border-ink-200', K.pasteF), inp = el('input');
      ta.rows = 8; ta.dir = 'auto'; ta.value = text || ''; ta.setAttribute('aria-label', K.pasteT); err.setAttribute('role', 'alert'); inp.type = 'file'; inp.accept = '.xlsx,.csv,.tsv,.txt'; inp.hidden = true;
      function read(o) { go.disabled = fl.disabled = true; err.textContent = ''; A.post(fd(Object.assign({ action: 'kb_rows_read', section: sec }, o))).then(function (j) { go.disabled = fl.disabled = false; if (!j.ok) { err.textContent = j.error || K.err; return; } preview(j, ta.value); }).catch(function () { go.disabled = fl.disabled = false; err.textContent = K.err; }); }
      go.onclick = function () { if (!ta.value.trim()) return ta.focus(); read({ text: ta.value }); }; fl.onclick = function () { inp.click(); }; inp.onchange = function () { if (inp.files[0]) read({ file: inp.files[0] }); inp.value = ''; };
      row.append(go, fl, inp); body.append(p, ta, err, row); ta.focus();
    }
    function preview(j, text) {
      var key = keyOf(sec), have = {}, dup = 0; form.querySelectorAll('.kb-row').forEach(function (r) { var v = A.rowVals(r); if ((v[key] || '').trim()) have[fold(v[key])] = 1; });
      var rows = j.rows.filter(function (r) { var k = fold(r[key]); if (!k) return true; if (have[k]) { dup++; return false; } have[k] = 1; return true; });
      body.replaceChildren(); if (dup) body.append(el('p', 'kb-imp-h', K.pasteDup.replace('%s', dup)));
      var row = el('div', 'kb-imp-b'), back = btn('btn-ghost !text-sm border border-ink-200', K.back); back.onclick = function () { first(text); };
      if (!rows.length) { body.append(el('p', 'kb-imp-h', K.pasteNone)); row.append(back); body.append(row); return; }
      var used = cols.filter(function (c) { return j.map.indexOf(c) > -1; }), wrap = el('div', 'kb-imp-t'), t = el('table'), tr = el('tr'); used.forEach(function (c) { var h = el('th', '', K.colNames[c]); h.scope = 'col'; tr.append(h); }); t.append(tr);
      rows.slice(0, 50).forEach(function (r) { var x = el('tr'); used.forEach(function (c) { var td = el('td', '', r[c]); td.dir = 'auto'; x.append(td); }); t.append(x); }); wrap.append(t); body.append(wrap);
      if (rows.length > 50) body.append(el('p', 'kb-imp-h', '+ ' + (rows.length - 50).toLocaleString('en-US')));
      var add = btn('btn-primary !text-sm', K.pasteAdd.replace('%s', rows.length.toLocaleString('en-US'))); row.append(add, back); body.append(row);
      add.onclick = function () { d.close(); put(form, sec, rows); };
    }
    first('');
  }
  function fill(form, r) { var n = A.blankRow(form); n.hidden = false; n.querySelectorAll('[data-col]').forEach(function (x) { x.value = r[x.dataset.col] || ''; }); return n; }
  function put(form, sec, rows) {
    var last = null, blanks = [].filter.call(form.querySelectorAll('.kb-row'), function (r) { return A.rowBlank(Object.assign(A.rowVals(r), { scope: '' })); });
    if (sec === 'services') {
      var box = form.querySelector('.kb-scopes'), oth = box.dataset.other, by = {}; box.querySelectorAll('.kb-scope').forEach(function (s) { by[fold(s.querySelector('.kb-sc-name').value || oth)] = s; });
      rows.forEach(function (r) { var nm = (r.scope || '').trim() || oth, k = fold(nm), s = by[k]; if (!s) { s = box.querySelector('.kb-scope').cloneNode(true); s.hidden = false; s.querySelector('.kb-rows').replaceChildren(); s.querySelector('.kb-sc-name').value = nm; box.append(s); by[k] = s; } last = fill(form, r); s.querySelector('.kb-rows').append(last); });
    } else { var rb = form.querySelector('.kb-rows'), f = document.createDocumentFragment(); rows.forEach(function (r) { last = fill(form, r); f.append(last); }); rb.append(f); }
    blanks.forEach(function (r) { r.remove(); }); A.save(form); if (last) { last.scrollIntoView({ block: 'center' }); var c = last.querySelector('[data-col]'); if (c) c.focus({ preventScroll: true }); }
  }

  /* تعارض الحفظ: النسختان جنبًا إلى جنب واختيار لكل سطر. يعيد المحتوى النهائي أو null */
  K.merge = function (form, d, mine) {
    return new Promise(function (done) {
      var cur = d.cur || {}, sec = form.dataset.section, rowsT = form.dataset.type === 'rows', items = [], out = {};
      function show(v, name) { if (v == null || v === '' || (Array.isArray(v) && !v.length)) return K.cfNone; return [].concat(v).map(function (x) { var o = form.querySelector('[name="d[' + name + '][]"][value="' + x + '"]'), s = form.querySelector('select[name="d[' + name + ']"] option[value="' + x + '"]'), l = o && o.closest('label'); return l ? l.textContent.trim() : s ? s.textContent : x; }).join('، '); }
      if (rowsT) {
        var key = keyOf(sec), oth = (form.querySelector('.kb-scopes') || { dataset: {} }).dataset.other, seen = {}, idx = function (l) { var m = {}, c = {}; (l || []).forEach(function (r) { var o = {}; Object.keys(r).forEach(function (k) { o[k] = String(r[k] || '').trim(); }); if (o.scope === oth) o.scope = ''; if (!Object.keys(o).some(function (k) { return k !== 'scope' && o[k]; })) return; var b = fold(o[key]) || '—'; c[b] = (c[b] || 0) + 1; m[b + '#' + c[b]] = o; }); return m; };
        var M = idx(mine.rows), T = idx(cur.rows), order = Object.keys(M).concat(Object.keys(T)).filter(function (k) { return seen[k] ? false : (seen[k] = 1); }); out.rows = [];
        var txt = function (r) { return r ? Object.keys(r).filter(function (k) { return r[k]; }).map(function (k) { return r[k]; }).join(' | ') : K.cfNone; };
        var norm = function (r) { return r ? Object.keys(r).sort().filter(function (k) { return r[k]; }).map(function (k) { return k + '=' + r[k]; }).join('\n') : ''; };
        order.forEach(function (k) { var a = M[k], b = T[k]; if (norm(a) === norm(b)) items.push({ same: a }); else items.push({ label: (a || b)[key] || '', a: txt(a), b: txt(b), va: a, vb: b, def: a ? 'a' : 'b' }); });
      } else Object.keys(mine).forEach(function (k) {
        var a = mine[k], b = cur[k], f = form.querySelector('[name="d[' + k + ']"]'), N = function (v) { return Array.isArray(v) ? v.slice().sort().join('|') : String(v == null ? '' : v).trim(); };
        if (N(a) === N(b)) { out[k] = a; return; } if (f && f.type === 'hidden') { out[k] = b || ''; return; }
        items.push({ k: k, label: (K.labels || {})[k] || (form.querySelector('h3') || {}).textContent || k, a: show(a, k), b: show(b, k), va: a, vb: b == null ? (Array.isArray(a) ? [] : '') : b, def: 'a' });
      });
      var diff = items.filter(function (x) { return !x.same; });
      function result() { items.forEach(function (x) { var v = x.same || (x.pick === 'b' ? x.vb : x.va); if (rowsT) { if (v) out.rows.push(v); } else out[x.k] = v; }); return out; }
      if (!diff.length) return done(result());
      var dl = dialog(K.cfT, true), l = d.last || {}, ok = false, list = el('div', 'kb-cf'), sv = btn('btn-primary !text-sm', K.cfSave), bar = el('div', 'kb-imp-b');
      dl.append(el('p', 'kb-hdlg-n', l.by ? K.cfBy.replace('%1$s', l.by).replace('%2$s', l.at) : K.cfAny));
      diff.forEach(function (x, i) {
        x.pick = x.def; var f = el('fieldset'), lg = el('legend', '', x.label); lg.dir = 'auto'; f.append(lg);
        [['a', K.cfMine, x.a], ['b', K.cfTheirs, x.b]].forEach(function (o) { var lb = el('label'), r = el('input'), s = el('span'), t = el('em', '', o[2]); r.type = 'radio'; r.name = 'kbcf' + i; r.checked = x.def === o[0]; r.onchange = function () { x.pick = o[0]; }; t.dir = 'auto'; s.append(el('b', '', o[1]), t); lb.append(r, s); f.append(lb); }); list.append(f);
      });
      sv.onclick = function () { ok = true; dl.close(); }; bar.append(sv); dl.append(list, bar); dl.addEventListener('close', function () { done(ok ? result() : null); });
    });
  };

  /* ما سيتغير عند استرجاع نسخة: أسطر تعود وأسطر تُحذف */
  K.diff = function (pre, old, now) {
    var bag = {}, back = 0; now.split('\n').forEach(function (l) { bag[l] = (bag[l] || 0) + 1; }); pre.textContent = '';
    old.split('\n').forEach(function (l) { if (!l && !old) return; var n; if (bag[l] > 0) { bag[l]--; n = el('span', '', l); } else { back++; n = el('ins', '', l); n.title = K.dfBack; } pre.append(n, '\n'); });
    var gone = now.split('\n').filter(function (l) { if (l && bag[l] > 0) { bag[l]--; return true; } return false; });
    if (!old) pre.append(K.histEmpty, '\n');
    if (!back && !gone.length) { pre.prepend(el('b', '', K.dfSame), '\n\n'); return; }
    if (back) pre.prepend(el('ins', '', K.dfBack + ': ' + back), '\n');
    if (gone.length) { pre.append('\n', el('b', '', K.dfGone + ': ' + gone.length), '\n'); gone.forEach(function (l) { pre.append(el('del', '', l), '\n'); }); }
  };

  /* قائمة الملفات: بحث، والمزيد، وتحديد جماعي */
  var list = document.getElementById('kb-files'), more = document.getElementById('kb-fmore'), fq = document.getElementById('kb-fq'), bar = document.getElementById('kb-fbar'), seq = 0;
  function load(reset) {
    var me = ++seq, q = fq ? fq.value.trim() : '', off = reset ? 0 : list.querySelectorAll('.kb-file:not([data-auto])').length; if (more) more.disabled = true;
    return fetch(K.filesU + '&off=' + off + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' }).then(function (r) { if (!r.ok || r.redirected) throw new Error('files'); return r.json(); }).then(function (j) {
      if (me !== seq) return; var t = document.createElement('template'); t.innerHTML = j.html;
      if (reset) list.querySelectorAll('.kb-file').forEach(function (x) { var ta = x.querySelector('.kb-prev textarea'); if (!(ta && ta.__dirty)) x.remove(); }); // نص مفتوح لم يُحفظ يبقى في مكانه
      [].slice.call(t.content.children).forEach(function (x) { if (!list.querySelector('.kb-file[data-id="' + x.dataset.id + '"]')) list.append(x); });
      var no = list.querySelector('.kb-fnone'); if (no) no.remove(); if (!list.querySelector('.kb-file')) list.append(el('p', 'kb-fnone text-sm text-ink-500', K.noFound));
      if (more) { more.hidden = !j.more; more.disabled = false; } count();
    }).catch(function () { if (me !== seq) return; if (more) more.disabled = false; A.say(K.err); });
  }
  if (more) more.onclick = function () { load(false); };
  if (fq) { var ft; fq.addEventListener('input', function () { clearTimeout(ft); ft = setTimeout(function () { load(true); }, 250); }); }
  K.filesReset = function (doc) { var m = doc.getElementById('kb-fmore'); if (more && m) more.hidden = m.hidden; if (fq) fq.value = ''; setTimeout(count, 0); };
  function picked() { return [].slice.call(list.querySelectorAll('.kb-fsel:checked')).filter(function (c) { return !c.closest('.kb-file').classList.contains('hidden'); }); }
  function count() { if (!bar) return; var n = picked().length; bar.hidden = !n; bar.querySelector('b').textContent = K.fSelN.replace('%s', n); }
  if (list && bar) {
    list.addEventListener('change', function (e) { if (e.target.matches('.kb-fsel')) count(); });
    bar.addEventListener('click', function (e) {
      var b = e.target.closest('[data-op]'); if (!b) return; var ps = picked(), op = b.dataset.op; if (!op) { ps.forEach(function (c) { c.checked = false; }); return count(); }
      (op === 'delete' ? A.ask(K.fDelQ.replace('%s', ps.length), { danger: true }) : Promise.resolve(true)).then(function (ok) { if (!ok) return; bar.querySelectorAll('button').forEach(function (x) { x.disabled = true; });
        return A.post(fd({ action: 'kb_files_bulk', op: op, ids: ps.map(function (c) { return c.closest('.kb-file').dataset.id; }).join(',') })).then(function (j) { if (!j.ok) return A.say(j.error || K.err);
          j.ids.forEach(function (id) { var r = list.querySelector('.kb-file[data-id="' + id + '"]'); if (!r) return; if (op === 'delete') return r.remove(); r.querySelector('.kb-fsel').checked = false; r.classList.toggle('opacity-60', op === 'off'); var on = r.querySelector('.kb-on'); if (on) on.checked = op === 'on'; });
          if (op === 'delete') { var fn = root.querySelector('.kb-fn'); if (fn) fn.textContent = Math.max(0, (parseInt(fn.textContent, 10) || 0) - j.ids.length) || ''; if (more && !more.hidden) return load(false); if (!list.querySelector('.kb-file') && !(fq && fq.value)) A.dot('files', false); }
        }).catch(function () { A.say(K.err); }); }).then(function () { bar.querySelectorAll('button').forEach(function (x) { x.disabled = false; }); count(); });
    });
  }

  /* نص ملف كبير: صفحات للقراءة مع بحث وتحميل */
  K.pager = function (row, box, d) {
    var hit = 0, id = row.dataset.id; box.replaceChildren();
    var hint = el('p', 'text-xs text-ink-500 mb-2', K.pgHint), top = el('div', 'kb-rtools'), q = el('input', 'input !mt-0 text-sm'), n = el('span', 'kb-rn'), pre = el('pre', 'kb-pgt'), nav = el('div', 'kb-imp-b'), pv = btn('btn-ghost !text-xs border border-ink-200', K.pgPrev), nx = btn('btn-ghost !text-xs border border-ink-200', K.pgNext), at = el('span', 'text-xs text-ink-500'), dl = btn('btn-ghost !text-xs border border-ink-200', K.dlTxt);
    q.type = 'search'; q.maxLength = 100; q.placeholder = K.pgFind + ' (Enter)'; q.setAttribute('aria-label', K.pgFind); n.setAttribute('role', 'status'); pre.dir = 'auto'; pre.tabIndex = 0; top.append(q, n); nav.append(pv, at, nx, dl); box.append(hint, top, pre, nav);
    function show(x) { d = x; pre.textContent = x.content; pre.scrollTop = 0; at.textContent = K.pgOf.replace('%1$s', x.pg + 1).replace('%2$s', x.pages); pv.disabled = !x.pg; nx.disabled = x.pg >= x.pages - 1; }
    function get(o) { return A.post(fd(Object.assign({ action: 'kb_file_get', id: id }, o))).then(function (j) { if (!j.ok) { A.say(j.error || K.getErr); return null; } return j; }).catch(function () { A.say(K.getErr); return null; }); }
    pv.onclick = function () { get({ pg: d.pg - 1 }).then(function (j) { if (j) show(j); }); }; nx.onclick = function () { get({ pg: d.pg + 1 }).then(function (j) { if (j) show(j); }); };
    q.addEventListener('input', function () { hit = 0; n.textContent = ''; });
    q.addEventListener('keydown', function (e) { if (e.key !== 'Enter') return; e.preventDefault(); var w = q.value.trim(); if (!w) return;
      get({ find: w, after: hit }).then(function (j) { if (!j) return; if (j.none) { n.textContent = K.noFound; return; } hit = j.hit; show(j); n.textContent = at.textContent;
        var t = pre.textContent, i = t.toLowerCase().indexOf(w.toLowerCase()); if (i < 0) return; var m = el('mark', '', t.slice(i, i + w.length)); pre.replaceChildren(t.slice(0, i), m, t.slice(i + w.length)); pre.scrollTop = m.offsetTop - pre.offsetTop - 60; }); });
    dl.onclick = function () { dl.disabled = true; var f = fd({ action: 'kb_file_get', id: id, raw: '1' }); fetch('index.php?p=knowledge', { method: 'POST', body: f, headers: { 'X-CSRF-Token': (document.querySelector('meta[name=csrf-token]') || {}).content || '' } }).then(function (r) { if (!r.ok || !/text\/plain/.test(r.headers.get('Content-Type') || '')) throw new Error('raw'); return r.blob(); }).then(function (b) { var a = el('a'); a.href = URL.createObjectURL(b); a.download = ((row.querySelector('.kb-name') || {}).textContent || 'text').trim().replace(/[\\\/:*?"<>|]+/g, '_').slice(0, 80) + '.txt'; a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000); }).catch(function () { A.say(K.getErr); }).then(function () { dl.disabled = false; }); };
    show(d);
  };
})();
