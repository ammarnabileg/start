/* النماذج: نسخ الروابط + منشئ الأسئلة (كل سؤال له إعداداته) */
(function () {
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]'); if (!b) return;
    var v = b.dataset.copy, t = b.textContent;
    (navigator.clipboard ? navigator.clipboard.writeText(v) : Promise.reject()).catch(function () { var i = document.createElement('input'); i.value = v; document.body.appendChild(i); i.select(); document.execCommand('copy'); i.remove(); });
    b.textContent = '✓'; setTimeout(function () { b.textContent = t; }, 1200);
  });

  var F = window.FM, form = document.getElementById('fm-ed'); if (!F || !form) return;
  var L = F.L, ro = F.ro, hq = document.getElementById('fm-q'), box = document.getElementById('fm-qs');
  var Q; try { Q = JSON.parse(hq.value || '[]'); } catch (e) { Q = []; } if (!Array.isArray(Q)) Q = [];
  var CH = { choice: 1, multi: 1, select: 1 }, PRE = { name: 1, phone: 1, slot: 1 };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var dirty = false, saved = document.getElementById('fm-saved');
  var mark = function () { dirty = true; if (saved) { saved.textContent = '● ' + L.unsaved; saved.className = 'fm-saved warn'; } };
  var sync = function () { hq.value = JSON.stringify(Q); };

  function preview(x) {
    if (CH[x.t]) {
      if (x.t === 'select') return '<div class="fq-pv fq-sel">' + esc(L.o) + ' ▾</div>';
      return '';
    }
    if (x.t === 'slot') {
      var b = x.b || (x.b = { d: [0, 1, 2, 3, 4], f: '10:00', to: '17:00', len: 30, ah: 14, nt: 3 });
      return '<div class="fq-slot"><div class="fm-days">' + L.days.map(function (dn, di) { return '<label><input type="checkbox" data-bd="' + di + '"' + (b.d.indexOf(di) > -1 ? ' checked' : '') + (ro ? ' disabled' : '') + '><span>' + esc(dn) + '</span></label>'; }).join('') + '</div>' +
        '<div class="fq-sg"><label><span>' + esc(L.bf) + '</span><input type="time" class="input" data-bk="f" value="' + esc(b.f) + '"></label><label><span>' + esc(L.bt) + '</span><input type="time" class="input" data-bk="to" value="' + esc(b.to) + '"></label>' +
        '<label><span>' + esc(L.blen) + '</span><select class="input" data-bk="len">' + [15, 20, 30, 45, 60, 90, 120].map(function (m) { return '<option' + (+b.len === m ? ' selected' : '') + '>' + m + '</option>'; }).join('') + '</select></label>' +
        '<label><span>' + esc(L.bah) + '</span><input type="number" min="1" max="60" class="input" data-bk="ah" value="' + (+b.ah) + '"></label><label><span>' + esc(L.bnt) + '</span><input type="number" min="0" max="168" class="input" data-bk="nt" value="' + (+b.nt) + '"></label></div>' +
        '<small class="fq-sh">' + esc(L.bhint) + '</small></div>';
    }
    if (x.t === 'bool') return '<div class="fq-pv fq-bool"><span>○ ' + esc(L.yes) + '</span><span>○ ' + esc(L.no) + '</span></div>';
    return '<div class="fq-pv fq-line' + (x.t === 'para' ? ' para' : '') + '">' + esc(L.ans) + ' · ' + esc(F.types[x.t] || '') + '</div>';
  }

  function draw() {
    box.innerHTML = Q.length ? '' : '<p class="fm-empty">' + esc(L.none) + '</p>';
    Q.forEach(function (x, i) {
      x.o = x.o || []; if (x.r === undefined) x.r = true;
      var c = document.createElement('div'); c.className = 'fq'; c.dataset.i = i;
      var mark2 = x.t === 'multi' ? '☐' : (x.t === 'choice' ? '○' : (i + 1) + '.');
      c.innerHTML =
        '<div class="fq-top"><input class="fq-q" dir="auto" maxlength="200" placeholder="' + esc(L.q) + '" value="' + esc(x.q || '') + '"' + (ro ? ' readonly' : '') + '>' +
        '<select class="fq-t"' + (ro ? ' disabled' : '') + '>' + Object.keys(F.types).map(function (k) { return '<option value="' + k + '"' + (x.t === k ? ' selected' : '') + '>' + (PRE[k] ? '★ ' : '') + esc(F.types[k]) + '</option>'; }).join('') + '</select>' + (PRE[x.t] ? '<span class="fq-pre" title="' + esc(L.pre || '') + '">★ ' + esc(L.pre || '') + '</span>' : '') + '</div>' +
        '<input class="fq-h" dir="auto" maxlength="300" placeholder="' + esc(L.h) + '" value="' + esc(x.h || '') + '"' + (ro ? ' readonly' : '') + '>' +
        (CH[x.t] ? '<div class="fq-opts">' + x.o.map(function (o, k) { return '<div class="fq-o"><span class="fq-m">' + (x.t === 'select' ? (k + 1) + '.' : mark2) + '</span><input dir="auto" maxlength="100" value="' + esc(o) + '" data-k="' + k + '"' + (ro ? ' readonly' : '') + '>' + (ro ? '' : '<button type="button" data-ok="' + k + '" aria-label="x">✕</button>') + '</div>'; }).join('') +
          (ro ? '' : '<div class="fq-o fq-onew"><span class="fq-m">' + (x.t === 'select' ? (x.o.length + 1) + '.' : mark2) + '</span><input dir="auto" maxlength="100" placeholder="' + esc(L.addO) + '" class="fq-oin"></div>') + '</div>' : preview(x)) +
        (ro ? '' : '<div class="fq-foot"><button type="button" data-a="up" title="' + esc(L.up) + '"' + (i ? '' : ' disabled') + '>↑</button><button type="button" data-a="down" title="' + esc(L.down) + '"' + (i < Q.length - 1 ? '' : ' disabled') + '>↓</button><button type="button" data-a="dup" title="' + esc(L.dup) + '">⧉</button><button type="button" data-a="del" title="' + esc(L.del) + '">🗑</button><i></i><label class="fq-req"><span>' + esc(L.req) + '</span><input type="checkbox"' + (x.r ? ' checked' : '') + '><b></b></label></div>');
      box.appendChild(c);
      if (ro) return;
      c.querySelector('.fq-q').addEventListener('input', function () { x.q = this.value; sync(); mark(); });
      c.querySelector('.fq-h').addEventListener('input', function () { x.h = this.value; sync(); mark(); });
      c.querySelector('.fq-t').addEventListener('change', function () { x.t = this.value; if (CH[x.t] && !x.o.length) x.o = [L.o + ' 1']; sync(); mark(); draw(); focusQ(i); });
      c.querySelector('.fq-req input').addEventListener('change', function () { x.r = this.checked; sync(); mark(); });
      c.querySelectorAll('.fq-o input[data-k]').forEach(function (inp) { inp.addEventListener('input', function () { x.o[+inp.dataset.k] = inp.value; sync(); mark(); }); });
      c.querySelectorAll('[data-bd]').forEach(function (cb) { cb.addEventListener('change', function () { var d = +cb.dataset.bd; x.b.d = x.b.d.filter(function (z) { return z !== d; }); if (cb.checked) x.b.d.push(d); x.b.d.sort(); sync(); mark(); }); });
      c.querySelectorAll('[data-bk]').forEach(function (inp) { inp.addEventListener('change', function () { var k = inp.dataset.bk; x.b[k] = (k === 'f' || k === 'to') ? inp.value : +inp.value; sync(); mark(); }); });
      c.querySelectorAll('[data-ok]').forEach(function (bt) { bt.onclick = function () { x.o.splice(+bt.dataset.ok, 1); sync(); mark(); draw(); }; });
      var oin = c.querySelector('.fq-oin');
      if (oin) {
        var add = function () { var v = oin.value.trim(); if (!v) return; x.o.push(v); sync(); mark(); draw(); var n = box.querySelectorAll('.fq')[i]; if (n) n.querySelector('.fq-oin').focus(); };
        oin.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); add(); } });
        oin.addEventListener('blur', add);
      }
      c.querySelector('.fq-foot').addEventListener('click', function (e) {
        var b = e.target.closest('[data-a]'); if (!b) return; var a = b.dataset.a;
        if (a === 'up' && i) { Q.splice(i - 1, 0, Q.splice(i, 1)[0]); }
        else if (a === 'down' && i < Q.length - 1) { Q.splice(i + 1, 0, Q.splice(i, 1)[0]); }
        else if (a === 'dup') { Q.splice(i + 1, 0, JSON.parse(JSON.stringify(x))); }
        else if (a === 'del') { Q.splice(i, 1); }
        sync(); mark(); draw();
      });
      c.addEventListener('focusin', function () { box.querySelectorAll('.fq').forEach(function (z) { z.classList.toggle('on', z === c); }); });
    });
  }
  function focusQ(i) { var n = box.querySelectorAll('.fq')[i]; if (n) { n.classList.add('on'); var q = n.querySelector('.fq-q'); if (q) q.focus(); } }

  document.querySelectorAll('[data-add]').forEach(function (b) {
    b.onclick = function () { var t = b.dataset.add; Q.push({ q: (t === 'slot' || t === 'name' || t === 'phone' || t === 'file' || t === 'email') ? (F.types[t] || '') : '', t: t, o: CH[t] ? [L.o + ' 1'] : [], r: t !== 'slot', h: '' }); sync(); mark(); draw(); focusQ(Q.length - 1); box.lastElementChild.scrollIntoView({ behavior: 'smooth', block: 'center' }); };
  });
  form.addEventListener('input', function (e) { if (!e.target.closest('#fm-qs')) mark(); });

  // حفظ بدون إعادة تحميل + تحديث المعاينة
  var ifr = document.getElementById('fm-if'), rl = function () { if (ifr) ifr.src = ifr.src.replace(/&_r=\d+/, '') + '&_r=' + Date.now(); };
  var rb = document.getElementById('fm-rl'); if (rb) rb.onclick = rl;
  form.addEventListener('submit', function (e) {
    e.preventDefault(); sync();
    Q.forEach(function (x) { if (!(x.q || '').trim()) x.q = L.untitled; x.o = (x.o || []).filter(function (o) { return (o || '').trim(); }); }); sync();
    var fd = new FormData(form); fd.append('_ajax', '1');
    fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
      if (!r.ok) throw 0; dirty = false; if (saved) { saved.textContent = L.saved; saved.className = 'fm-saved ok'; } rl();
    }).catch(function () { form.submit(); });
  });
  document.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.submit(); } });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  draw();
})();

/* QR لكل نموذج + تنزيله + إظهار إعدادات الحجز */
(function () {
  function svg(u, cs) { try { var q = qrcode(0, 'M'); q.addData(u); q.make(); return q.createSvgTag({ cellSize: cs, margin: 2 }); } catch (e) { return ''; } }
  if (window.qrcode) document.querySelectorAll('[data-qr]').forEach(function (el) { el.innerHTML = svg(el.getAttribute('data-qr'), el.classList.contains('fm-qr-lg') ? 4 : 3); });
  document.querySelectorAll('[data-qrdl]').forEach(function (b) {
    b.addEventListener('click', function () {
      var box = document.querySelector('.fm-qr-lg'); if (!box || !window.qrcode) return;
      var u = box.getAttribute('data-qr'), q = qrcode(0, 'M'); q.addData(u); q.make();
      var n = q.getModuleCount(), s = 12, m = 4, c = document.createElement('canvas'); c.width = c.height = (n + m * 2) * s;
      var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.fillStyle = '#000';
      for (var r = 0; r < n; r++) for (var k = 0; k < n; k++) if (q.isDark(r, k)) x.fillRect((k + m) * s, (r + m) * s, s, s);
      var a = document.createElement('a'); a.download = 'qr-' + (b.getAttribute('data-qrdl') || 'form').replace(/[^\w\u0600-\u06FF-]+/g, '-') + '.png'; a.href = c.toDataURL('image/png'); a.click();
    });
  });
})();

/* تبويبات المحرر: الأسئلة / الإعدادات / الردود */
(function () {
  var nav = document.querySelector('.fm-nav'); if (!nav) return;
  var G = { 'fm-qs': ['.fm-head', '#fm-qs', '.fm-addrow'], 'fm-set': ['#fm-set'], 'fm-res': ['#fm-res'] };
  function show(id) {
    if (!G[id]) id = 'fm-qs';
    Object.keys(G).forEach(function (k) { G[k].forEach(function (s) { document.querySelectorAll(s).forEach(function (el) { el.hidden = k !== id; }); }); });
    nav.querySelectorAll('a').forEach(function (a) { a.classList.toggle('on', a.getAttribute('href') === '#' + id); });
    try { history.replaceState(null, '', '#' + id); } catch (e) {}
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  nav.addEventListener('click', function (e) { var a = e.target.closest('a[href^="#"]'); if (!a) return; e.preventDefault(); show(a.getAttribute('href').slice(1)); });
  show((location.hash || '#fm-qs').slice(1));
})();

/* ألوان جاهزة في الإعدادات */
(function () { var inp = document.querySelector('.fs-cc input'); if (!inp) return;
  document.querySelectorAll('[data-sc]').forEach(function (b) { b.addEventListener('click', function () { inp.value = b.dataset.sc; inp.dispatchEvent(new Event('input', { bubbles: true })); document.querySelectorAll('[data-sc]').forEach(function (x) { x.classList.toggle('on', x === b); }); }); });
  inp.addEventListener('input', function () { document.querySelectorAll('[data-sc]').forEach(function (x) { x.classList.toggle('on', x.dataset.sc.toLowerCase() === inp.value.toLowerCase()); }); });
})();

/* الردود: ملخص / فردي / جدول */
(function () {
  var D = window.FR, view = document.getElementById('fr-view'); if (!D || !view) return;
  var L = D.L, R = D.R, Q = D.Q, mode = 'sum', idx = 0, term = '';
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var cols = Q.map(function (q) { return q.q; }); R.forEach(function (r) { Object.keys(r.a).forEach(function (k) { if (cols.indexOf(k) < 0) cols.push(k); }); });
  function val(v) { v = String(v == null ? '' : v); var m = v.match(/^(.*) — (https?:\/\/\S+p=forms&file=\S+)$/); return m ? '<a class="fr-file" href="' + esc(m[2]) + '" target="_blank">📎 ' + esc(m[1]) + '</a>' : esc(v); }
  function rows() { if (!term) return R; var t = term.toLowerCase(); return R.filter(function (r) { return JSON.stringify(r.a).toLowerCase().indexOf(t) > -1 || r.at.indexOf(t) > -1; }); }
  var CH = { choice: 1, select: 1, bool: 1, multi: 1 };
  function sum(list) {
    return '<div class="fr-sum">' + Q.map(function (q) {
      var got = list.map(function (r) { return r.a[q.q]; }).filter(function (v) { return v != null && String(v).trim() !== ''; });
      var head = '<div class="fr-qh"><b>' + esc(q.q) + '</b><small>' + got.length + ' ' + esc(L.answers) + '</small></div>';
      if (CH[q.t]) {
        var c = {}; got.forEach(function (v) { (q.t === 'multi' ? String(v).split('، ') : [String(v)]).forEach(function (x) { c[x] = (c[x] || 0) + 1; }); });
        var keys = Object.keys(c).sort(function (a, b) { return c[b] - c[a]; }), tot = got.length || 1;
        return '<div class="fr-card">' + head + keys.map(function (k, i) { var pc = Math.round(c[k] / tot * 100); return '<div class="fr-row' + (i ? '' : ' top') + '"><span class="fr-lb">' + esc(k) + '</span><span class="fr-tr"><i style="width:' + pc + '%"></i></span><span class="fr-pc">' + pc + '% <small>(' + c[k] + ')</small></span></div>'; }).join('') + '</div>';
      }
      return '<div class="fr-card">' + head + '<div class="fr-list">' + (got.length ? got.slice(0, 8).map(function (v) { return '<div>' + val(v) + '</div>'; }).join('') : '<div class="fr-mut">' + esc(L.empty) + '</div>') + '</div></div>';
    }).join('') + '</div>';
  }
  function one(list) {
    if (!list.length) return '<div class="fr-mut fr-pad">' + esc(L.none) + '</div>';
    if (idx >= list.length) idx = list.length - 1; var r = list[idx];
    return '<div class="fr-nav"><button type="button" class="fs-btn" data-p="-1"' + (idx ? '' : ' disabled') + '>→ ' + esc(L.prev) + '</button><span><b>' + (idx + 1) + '</b> ' + esc(L.of) + ' ' + list.length + '</span><button type="button" class="fs-btn" data-p="1"' + (idx < list.length - 1 ? '' : ' disabled') + '>' + esc(L.next) + ' ←</button></div>' +
      '<div class="fr-card fr-one"><div class="fr-meta"><span>🕒 ' + esc(r.at) + '</span>' + (r.lead ? '<a class="fs-btn" href="' + esc(r.lead) + '">' + esc(L.lead) + ' ↗</a>' : '') + '</div>' +
      cols.map(function (k) { var v = r.a[k]; return '<div class="fr-qa"><small>' + esc(k) + '</small><div>' + (v != null && String(v) !== '' ? val(v) : '<span class="fr-mut">' + esc(L.empty) + '</span>') + '</div></div>'; }).join('') + '</div>';
  }
  function tbl(list) {
    if (!list.length) return '<div class="fr-mut fr-pad">' + esc(L.none) + '</div>';
    return '<div class="fr-tbl"><table><thead><tr><th>#</th><th>' + esc(L.date) + '</th>' + cols.map(function (c) { return '<th>' + esc(c) + '</th>'; }).join('') + '<th></th></tr></thead><tbody>' +
      list.map(function (r, i) { return '<tr data-i="' + i + '"><td class="fr-mut">' + (list.length - i) + '</td><td class="fr-d">' + esc(r.at) + '</td>' + cols.map(function (c) { return '<td>' + val(r.a[c]) + '</td>'; }).join('') + '<td>' + (r.lead ? '<a href="' + esc(r.lead) + '" class="fr-file">↗</a>' : '') + '</td></tr>'; }).join('') + '</tbody></table></div>';
  }
  function draw() { var l = rows(); view.innerHTML = mode === 'sum' ? sum(l) : mode === 'one' ? one(l) : tbl(l); }
  document.getElementById('fr-seg').addEventListener('click', function (e) { var b = e.target.closest('[data-v]'); if (!b) return; mode = b.dataset.v; this.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); }); draw(); });
  document.getElementById('fr-q').addEventListener('input', function () { term = this.value.trim(); idx = 0; draw(); });
  document.getElementById('fr-q').addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  view.addEventListener('click', function (e) { var b = e.target.closest('[data-p]'); if (b) { idx += +b.dataset.p; draw(); return; } var tr = e.target.closest('tr[data-i]'); if (tr && !e.target.closest('a')) { idx = +tr.dataset.i; mode = 'one'; document.querySelectorAll('#fr-seg button').forEach(function (x) { x.classList.toggle('on', x.dataset.v === 'one'); }); draw(); } });
  document.addEventListener('keydown', function (e) { if (mode !== 'one' || /input|textarea|select/i.test(e.target.tagName)) return; if (e.key === 'ArrowLeft') { var n = view.querySelector('[data-p="1"]'); if (n && !n.disabled) n.click(); } if (e.key === 'ArrowRight') { var p = view.querySelector('[data-p="-1"]'); if (p && !p.disabled) p.click(); } });
  draw();
})();
