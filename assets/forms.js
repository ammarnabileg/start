/* النماذج: نسخ الروابط + منشئ الأسئلة (كل سؤال له إعداداته) */
(function () {
  var C0 = window.FMC || {};
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]'); if (!b) return; var v = b.dataset.copy;
    (navigator.clipboard && window.isSecureContext ? navigator.clipboard.writeText(v) : Promise.reject()).catch(function () { var i = document.createElement('textarea'); i.value = v; i.style.position = 'fixed'; i.style.opacity = 0; document.body.appendChild(i); i.select(); var ok = document.execCommand('copy'); i.remove(); if (!ok) throw 0; })
      .then(function () { fxToast(C0.copied); }, function () { fxToast((C0.copyFail || '') + v, 'error'); });
  });

  var F = window.FM, form = document.getElementById('fm-ed'); if (!F || !form) return;
  var L = F.L, ro = F.ro, hq = document.getElementById('fm-q'), box = document.getElementById('fm-qs');
  var Q; try { Q = JSON.parse(hq.value || '[]'); } catch (e) { Q = []; } if (!Array.isArray(Q)) Q = [];
  var CH = { choice: 1, multi: 1, select: 1 }, PRE = { name: 1, phone: 1, slot: 1 };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var dirty = false, ver = 0, saved = document.getElementById('fm-saved');
  var mark = function () { dirty = true; ver++; if (saved) { saved.textContent = L.unsaved; saved.className = 'fm-saved warn'; } };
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

  /* شرط الظهور: على سؤال اختيار أو نعم/لا يسبقه */
  var opts = function (s) { return s.t === 'bool' ? [['yes', L.yes], ['no', L.no]] : CH[s.t] ? (s.o || []).filter(function (o) { return (o || '').trim(); }).map(function (o) { return [o, o]; }) : []; };
  var srcOf = function (i) { return Q.slice(0, i).filter(function (s) { return opts(s).length; }); };
  /* إعادة تسمية خيار تنتقل إلى الشروط عند انتهاء الكتابة، لا مع كل حرف: نص مؤقت قد يطابق خيارًا آخر */
  var pend = null; function flush() { if (!pend) return; var p = pend, nv = p.x.o[p.k]; pend = null; Q.forEach(function (z) { if (z.if && z.if.k === p.x.k) z.if.v = z.if.v.map(function (v) { return v === p.was ? nv : v; }).filter(function (v, i, a) { return a.indexOf(v) === i; }); }); sync(); }
  function clean() { flush(); Q.forEach(function (x) { if (!x.k) x.k = 'q' + Math.random().toString(36).slice(2, 9).padEnd(7, '0'); });
    Q.forEach(function (x, i) { if (!x.if) return; var s = srcOf(i).filter(function (z) { return z.k === x.if.k; })[0], v = s ? opts(s).map(function (o) { return o[0]; }).filter(function (o) { return x.if.v.indexOf(o) > -1; }) : []; if (v.length) { x.if.v = v; return; } delete x.if; sync(); fxToast(L.ifGone.replace('%s', x.q || L.untitled), 'error'); }); }
  function cond(x, i) { var ss = srcOf(i); if (ro || !ss.length) return ''; var cur = x.if ? ss.filter(function (s) { return s.k === x.if.k; })[0] : null;
    return '<div class="fq-if"><select class="fq-ifs" aria-label="' + esc(L.ifShow) + '"><option value="">' + esc(L.ifAlways) + '</option>' + ss.map(function (s) { return '<option value="' + esc(s.k) + '"' + (s === cur ? ' selected' : '') + '>' + esc(L.ifWhen.replace('%s', s.q || L.untitled)) + '</option>'; }).join('') + '</select>' +
      (cur ? '<div class="fq-ifv" role="group" aria-label="' + esc(L.ifAny) + '">' + opts(cur).map(function (o) { return '<label><input type="checkbox" value="' + esc(o[0]) + '"' + (x.if.v.indexOf(o[0]) > -1 ? ' checked' : '') + '><span>' + esc(o[1]) + '</span></label>'; }).join('') + '</div>' : '') + '</div>'; }

  function draw() {
    clean();
    box.innerHTML = Q.length ? '' : '<p class="fm-empty">' + esc(L.none) + '</p>';
    Q.forEach(function (x, i) {
      x.o = x.o || []; if (x.r === undefined) x.r = true;
      var c = document.createElement('div'); c.className = 'fq'; c.dataset.i = i;
      var mark2 = x.t === 'multi' ? '☐' : (x.t === 'choice' ? '○' : (i + 1) + '.');
      c.innerHTML =
        '<div class="fq-top"><input class="fq-q" dir="auto" maxlength="200" aria-label="' + esc(L.q) + ' ' + (i + 1) + '" placeholder="' + esc(L.q) + '" value="' + esc(x.q || '') + '"' + (ro ? ' readonly' : '') + '>' +
        '<select class="fq-t" aria-label="' + esc(L.type) + '"' + (ro ? ' disabled' : '') + '>' + Object.keys(F.types).map(function (k) { return '<option value="' + k + '"' + (x.t === k ? ' selected' : '') + '>' + esc(F.types[k]) + '</option>'; }).join('') + '</select>' + (PRE[x.t] ? '<span class="fq-pre" title="' + esc(L.pre || '') + '">' + esc(L.pre || '') + '</span>' : '') + '</div>' +
        '<input class="fq-h" dir="auto" maxlength="300" aria-label="' + esc(L.h) + '" placeholder="' + esc(L.h) + '" value="' + esc(x.h || '') + '"' + (ro ? ' readonly' : '') + '>' +
        (CH[x.t] ? '<div class="fq-opts">' + x.o.map(function (o, k) { return '<div class="fq-o"><span class="fq-m">' + (x.t === 'select' ? (k + 1) + '.' : mark2) + '</span><input dir="auto" maxlength="100" value="' + esc(o) + '" data-k="' + k + '" aria-label="' + esc(L.o) + ' ' + (k + 1) + '"' + (ro ? ' readonly' : '') + '>' + (ro ? '' : '<button type="button" data-ok="' + k + '" aria-label="' + esc(L.delO.replace('%s', o)) + '">✕</button>') + '</div>'; }).join('') +
          (ro ? '' : '<div class="fq-o fq-onew"><span class="fq-m">' + (x.t === 'select' ? (x.o.length + 1) + '.' : mark2) + '</span><input dir="auto" maxlength="100" aria-label="' + esc(L.addO) + '" placeholder="' + esc(L.addO) + '" class="fq-oin"></div>') + '</div>' : preview(x)) +
        cond(x, i) + (ro ? '' : '<div class="fq-foot"><button type="button" data-a="up" aria-label="' + esc(L.up) + '" title="' + esc(L.up) + '"' + (i ? '' : ' disabled') + '>↑</button><button type="button" data-a="down" aria-label="' + esc(L.down) + '" title="' + esc(L.down) + '"' + (i < Q.length - 1 ? '' : ' disabled') + '>↓</button><button type="button" data-a="dup" aria-label="' + esc(L.dup) + '" title="' + esc(L.dup) + '">' + (window.uic ? uic('copy', 'w-4 h-4') : '⧉') + '</button><button type="button" data-a="del" aria-label="' + esc(L.del) + '" title="' + esc(L.del) + '">' + (window.uic ? uic('trash', 'w-4 h-4') : '✕') + '</button><i></i><label class="fq-req"><span>' + esc(L.req) + '</span><input type="checkbox"' + (x.r ? ' checked' : '') + '><b></b></label></div>');
      box.appendChild(c);
      if (ro) return;
      c.querySelector('.fq-q').addEventListener('input', function () { x.q = this.value; sync(); mark(); });
      c.querySelector('.fq-h').addEventListener('input', function () { x.h = this.value; sync(); mark(); });
      c.querySelector('.fq-t').addEventListener('change', function () { x.t = this.value; if (CH[x.t] && !x.o.length) x.o = [L.o + ' 1']; sync(); mark(); draw(); focusQ(i); });
      c.querySelector('.fq-req input').addEventListener('change', function () { x.r = this.checked; sync(); mark(); });
      c.querySelectorAll('.fq-o input[data-k]').forEach(function (inp) { inp.addEventListener('input', function () { var k = +inp.dataset.k; if (!pend || pend.x !== x || pend.k !== k) { flush(); pend = { x: x, k: k, was: x.o[k] }; } x.o[k] = inp.value; sync(); mark(); }); inp.addEventListener('change', function () { flush(); if (Q.some(function (z) { return z.if && z.if.k === x.k; })) setTimeout(function () { if (!box.contains(document.activeElement)) draw(); }, 200); }); });
      var ifs = c.querySelector('.fq-ifs'); if (ifs) ifs.addEventListener('change', function () { var s = Q.filter(function (z) { return z.k === ifs.value; })[0]; if (s) x.if = { k: s.k, v: [opts(s)[0][0]] }; else delete x.if; sync(); mark(); draw(); var n = box.querySelectorAll('.fq')[i]; n = n && n.querySelector('.fq-ifs'); if (n) n.focus(); });
      c.querySelectorAll('.fq-ifv input').forEach(function (cb) { cb.addEventListener('change', function () { var v = [].filter.call(c.querySelectorAll('.fq-ifv input'), function (z) { return z.checked; }).map(function (z) { return z.value; }); if (!v.length) { cb.checked = true; return; } x.if.v = v; sync(); mark(); }); });
      c.querySelectorAll('[data-bd]').forEach(function (cb) { cb.addEventListener('change', function () { var d = +cb.dataset.bd; x.b.d = x.b.d.filter(function (z) { return z !== d; }); if (cb.checked) x.b.d.push(d); x.b.d.sort(function (m, n) { return m - n; }); sync(); mark(); }); });
      c.querySelectorAll('[data-bk]').forEach(function (inp) { inp.addEventListener('change', function () { var k = inp.dataset.bk; x.b[k] = (k === 'f' || k === 'to') ? inp.value : +inp.value; sync(); mark(); }); });
      c.querySelectorAll('[data-ok]').forEach(function (bt) { bt.onclick = function () { flush(); x.o.splice(+bt.dataset.ok, 1); sync(); mark(); draw(); }; });
      var oin = c.querySelector('.fq-oin');
      if (oin) {
        var add = function () { var v = oin.value.trim(); if (!v) return; x.o.push(v); sync(); mark(); draw(); var n = box.querySelectorAll('.fq')[i]; if (n) n.querySelector('.fq-oin').focus(); };
        oin.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); add(); } });
        oin.addEventListener('blur', function () { var v = oin.value.trim(); if (!v) return; x.o.push(v); oin.value = ''; sync(); mark(); setTimeout(function () { var a = document.activeElement, k = box.contains(a) && a.matches('input,select,textarea') ? [a.closest('.fq').dataset.i, [].indexOf.call(a.closest('.fq').querySelectorAll('input,select,textarea'), a)] : null; draw(); if (k) { var q = box.querySelectorAll('.fq')[k[0]], el = q && q.querySelectorAll('input,select,textarea')[k[1] + (+k[0] === i && k[1] > 1 ? 1 : 0)]; if (el) el.focus(); } }, 150); });
      }
      c.querySelector('.fq-foot').addEventListener('click', function (e) {
        var b = e.target.closest('[data-a]'); if (!b) return; var a = b.dataset.a;
        if (a === 'up' && i) { Q.splice(i - 1, 0, Q.splice(i, 1)[0]); }
        else if (a === 'down' && i < Q.length - 1) { Q.splice(i + 1, 0, Q.splice(i, 1)[0]); }
        else if (a === 'dup') { if (x.t === 'slot') { fxToast(L.oneSlot, 'error'); return; } if (Q.length >= 40) { fxToast(L.max, 'error'); return; } var cp = JSON.parse(JSON.stringify(x)); delete cp.k; Q.splice(i + 1, 0, cp); }
        else if (a === 'del') { fxAsk(L.delQ.replace('%s', x.q || L.untitled), { danger: true }).then(function (ok) { if (!ok) return; var at = Q.indexOf(x); if (at > -1) Q.splice(at, 1); sync(); mark(); draw(); focusQ(Math.min(at, Q.length - 1)); }); return; }
        sync(); mark(); draw(); var nn = a === 'up' ? i - 1 : i + 1, bt2 = box.querySelectorAll('.fq')[nn]; bt2 = bt2 && bt2.querySelector('[data-a="' + a + '"]'); if (bt2 && !bt2.disabled) bt2.focus(); else focusQ(nn);
      });
      c.addEventListener('focusin', function () { box.querySelectorAll('.fq').forEach(function (z) { z.classList.toggle('on', z === c); }); });
    });
  }
  function focusQ(i) { var n = box.querySelectorAll('.fq')[i]; if (n) { n.classList.add('on'); var q = n.querySelector('.fq-q'); if (q) q.focus(); } }

  document.querySelectorAll('[data-add]').forEach(function (b) {
    b.onclick = function () { var t = b.dataset.add; if (Q.length >= 40) { fxToast(L.max, 'error'); return; } if (t === 'slot' && Q.some(function (x) { return x.t === 'slot'; })) { fxToast(L.oneSlot, 'error'); return; } Q.push({ q: (t === 'slot' || t === 'name' || t === 'phone' || t === 'file' || t === 'email') ? (F.types[t] || '') : '', t: t, o: CH[t] ? [L.o + ' 1'] : [], r: t !== 'slot', h: '' }); sync(); mark(); draw(); focusQ(Q.length - 1); box.lastElementChild.scrollIntoView({ behavior: 'smooth', block: 'center' }); };
  });
  form.addEventListener('input', function (e) { if (!e.target.closest('#fm-qs,#fm-res')) mark(); }); // البحث في الردود ليس تعديلًا على النموذج

  // حفظ بدون إعادة تحميل + تحديث المعاينة
  var ifr = document.getElementById('fm-if'), rl = function () { if (ifr) ifr.src = ifr.src.replace(/&_r=\d+/, '') + '&_r=' + Date.now(); };
  var rb = document.getElementById('fm-rl'); if (rb) rb.onclick = rl;
  var busy = false, sb = document.getElementById('fm-save'), rev = document.getElementById('fm-rev');
  function save(force) {
    if (busy) return; flush(); busy = true; sb.disabled = true; sb.setAttribute('aria-busy', 'true');
    Q.forEach(function (x) { x.o = (x.o || []).filter(function (o) { return (o || '').trim(); }); }); sync();
    var my = ver, fd = new FormData(form); fd.append('_ajax', '1'); if (force) fd.append('force', '1'); saved.textContent = L.saving; saved.className = 'fm-saved';
    var end = function () { busy = false; sb.disabled = false; sb.removeAttribute('aria-busy'); };
    var bad = function (m) { saved.textContent = L.unsaved; saved.className = 'fm-saved warn'; fxToast(m, 'error'); };
    fetch(location.href.split('#')[0], { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (r) {
      end();
      if (r.conflict) { bad(r.error); fxAsk(L.conf, { ok: L.confOk }).then(function (ok) { if (ok) save(true); }); return; }
      if (!r.ok) { bad(r.error || L.fail); if (r.badQ != null) { var tb = document.querySelector('[data-tab="fm-qs"]'); if (tb) tb.click(); focusQ(r.badQ); } return; }
      if (r.live && form.elements.on) { form.elements.on.checked = true; fxToast(r.message, 'success'); }
      rev.value = r.rev; var pl = document.querySelector('.fs-pill'), on = form.elements.on && form.elements.on.checked; if (pl) { pl.classList.toggle('on', on); pl.lastElementChild.textContent = on ? pl.dataset.on : pl.dataset.off; } // الشارة كانت تبقى على حالتها القديمة بعد الحفظ
      var h = document.getElementById('fm-h1'); if (h) h.textContent = form.elements.title.value;
      if (my === ver) { dirty = false; saved.textContent = L.saved; saved.className = 'fm-saved ok'; var inBox = box.contains(document.activeElement); if (Array.isArray(r.q)) { if (inBox) r.q.forEach(function (n, i) { if (Q[i]) Q[i].k = n.k; }); else { Q = r.q; draw(); } sync(); } }
      else { saved.textContent = L.unsaved; saved.className = 'fm-saved warn'; }
      if (r.warn) fxToast(r.warn, 'error'); rl();
    }).catch(function () { end(); bad(L.fail); });
  }
  form.addEventListener('submit', function (e) { e.preventDefault(); save(false); });
  document.addEventListener('keydown', function (e) { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); if (dirty) save(false); } });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  // استعادة نسخة سابقة: لا تضيع تعديلات لم تُحفظ بلا سؤال
  var vb = document.getElementById('fm-vers'); if (vb) vb.addEventListener('click', function (e) { var b = e.target.closest('[data-ver]'); if (!b) return;
    fxAsk(dirty ? L.verD : L.verQ, { ok: L.verOk }).then(function (ok) { if (!ok) return; b.disabled = true; var fd = new FormData(); fd.append('_csrf', form.elements._csrf.value); fd.append('_ajax', '1'); fd.append('action', 'ver'); fd.append('id', vb.dataset.id); fd.append('ver', b.dataset.ver); fd.append('rev', rev.value);
      fetch(location.href.split('#')[0], { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (r) { b.disabled = false; if (!r.ok) { fxToast(r.conflict ? L.verC : r.error || L.fail, 'error'); return; } fxToast(r.message, 'success'); dirty = false; setTimeout(function () { location.reload(); }, 900); }).catch(function () { b.disabled = false; fxToast(L.fail, 'error'); }); }); });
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

/* البحث في قائمة النماذج */
(function () { var q = document.getElementById('fm-find'); if (!q) return; var cards = [].slice.call(document.querySelectorAll('.fm-card')), no = document.getElementById('fm-none'), n = document.getElementById('fm-fn'), tpl = n.textContent;
  function go() { var t = q.value.trim().toLowerCase(), c = 0; cards.forEach(function (x) { var hit = !t || x.dataset.q.indexOf(t) > -1; x.hidden = !hit; if (hit) c++; }); no.hidden = c > 0; n.textContent = tpl.replace(/\d+/, c); }
  q.addEventListener('input', go); document.getElementById('fm-clr').addEventListener('click', function () { q.value = ''; go(); q.focus(); }); })();

/* تبويبات المحرر: الأسئلة / الإعدادات / الردود */
(function () {
  var nav = document.querySelector('.fm-nav'); if (!nav) return; var tabs = [].slice.call(nav.querySelectorAll('[data-tab]'));
  var G = { 'fm-qs': ['.fm-head', '#fm-qs', '.fm-addrow'], 'fm-set': ['#fm-set'], 'fm-res': ['#fm-res'] };
  function show(id, first) {
    if (!G[id]) id = 'fm-qs';
    Object.keys(G).forEach(function (k) { G[k].forEach(function (s) { document.querySelectorAll(s).forEach(function (el) { el.hidden = k !== id; }); }); });
    tabs.forEach(function (b) { var on = b.dataset.tab === id; b.setAttribute('aria-selected', on ? 'true' : 'false'); b.tabIndex = on ? 0 : -1; });
    if (!first) try { history.replaceState(null, '', '#' + id); } catch (e) {}
    if (id === 'fm-res') { window.frOpen = 1; document.dispatchEvent(new Event('fr-open')); }
  }
  nav.addEventListener('click', function (e) { var b = e.target.closest('[data-tab]'); if (b) show(b.dataset.tab); });
  nav.addEventListener('keydown', function (e) { var i = tabs.indexOf(document.activeElement), d = e.key === 'ArrowLeft' ? 1 : e.key === 'ArrowRight' ? -1 : 0; if (i < 0 || !d) return; if (document.documentElement.dir !== 'rtl') d = -d; var n = tabs[(i + d + tabs.length) % tabs.length]; show(n.dataset.tab); n.focus(); });
  window.addEventListener('hashchange', function () { show(location.hash.slice(1), true); });
  show((location.hash || '#fm-qs').slice(1), true);
})();

/* ألوان جاهزة في الإعدادات */
(function () { var inp = document.querySelector('.fs-cc input'); if (!inp) return;
  document.querySelectorAll('[data-sc]').forEach(function (b) { b.addEventListener('click', function () { inp.value = b.dataset.sc; inp.dispatchEvent(new Event('input', { bubbles: true })); document.querySelectorAll('[data-sc]').forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); }); });
  inp.addEventListener('input', function () { document.querySelectorAll('[data-sc]').forEach(function (x) { var on = x.dataset.sc.toLowerCase() === inp.value.toLowerCase(); x.classList.toggle('on', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); }); var hd = document.querySelector('.fm-head'); if (hd) hd.style.setProperty('--fc', inp.value); });
})();

/* الردود: ملخص / فردي / جدول. كلها من الخادم، فالبحث والتصفية والملخص على كل الردود لا على المعروض */
(function () {
  var D = window.FR, $ = function (i) { return document.getElementById(i); }, view = $('fr-view'); if (!D || !view) return;
  var L = D.L, Q = D.Q, R = [], total = 0, more = false, SUM = null, mode = 'sum', idx = 0, all = {}, sel = {}, turn = 0, state = 'load', RTL = document.documentElement.dir === 'rtl', AP = RTL ? '→ ' : '← ', AN = RTL ? ' ←' : ' →', cols = [];
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var st = $('fr-st'), qi = $('fr-q'), df = $('fr-from'), dt = $('fr-to'), csv = $('fr-csv'), csv0 = csv.getAttribute('href');
  function flt() { var o = ''; [['q', qi.value.trim()], ['st', st.value], ['from', df.value], ['to', dt.value]].forEach(function (x) { if (x[1]) o += '&' + x[0] + '=' + encodeURIComponent(x[1]); }); return o; }
  function get(q) { return fetch(D.u + q, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw 0; return j; }); }
  function setCols() { cols = Q.map(function (q) { return q.q; }); R.forEach(function (r) { Object.keys(r.a).forEach(function (k) { if (cols.indexOf(k) < 0) cols.push(k); }); }); }
  // كل تغيير في التصفية يعيد القائمة والملخص. الرد المتأخر من تصفية سابقة يُهمل
  function load() {
    var my = ++turn, f = flt(); R = []; SUM = null; all = {}; sel = {}; idx = 0; total = 0; more = false; state = 'load'; csv.href = csv0 + f; draw();
    Promise.all([get('rows' + f), get('sum' + f)]).then(function (x) { if (my !== turn) return; R = x[0].rows; total = x[0].total; more = x[0].more; SUM = x[1].q; state = 'ok'; setCols(); draw(); }).catch(function () { if (my === turn) { state = 'err'; draw(); } });
  }
  function older(then) { var my = turn, b = $('fr-more'); b.disabled = true; return get('rows' + flt() + '&before=' + R[R.length - 1].id).then(function (j) { if (my !== turn) return; R = R.concat(j.rows); more = j.more; if (!more) total = R.length; setCols(); if (then) then(); draw(); }).catch(function () { fxToast(L.fail, 'error'); }).then(function () { b.disabled = false; }); }
  // رابط الملف: من خادمنا وبالصيغة التي نكتبها نحن فقط. زائر يكتب رابطًا مشابهًا يظهر نصًا عاديًا
  function val(v) { v = String(v == null ? '' : v); var p = v.lastIndexOf(' — ' + D.fp), u = p > -1 ? v.slice(p + 3) : ''; return u && /^[a-f0-9]{32}\.[a-z0-9]{2,5}$/.test(u.slice(D.fp.length)) ? '<a class="fr-file" href="' + esc(u) + '" target="_blank" rel="noopener">' + (window.uic ? uic('file', 'w-4 h-4 inline') + ' ' : '') + esc(v.slice(0, p)) + '</a>' : esc(v); }
  var CH = { choice: 1, select: 1, bool: 1, multi: 1 };
  function sum() {
    if (!total) return none();
    return '<div class="fr-sum">' + Q.map(function (q, i) { var g = SUM[i] || { n: 0, c: [], l: [] };
      var head = '<div class="fr-qh"><b>' + esc(q.q) + '</b><small>' + esc(L.answers.replace('%s', g.n)) + '</small></div>';
      if (CH[q.t]) return '<div class="fr-card">' + head + g.c.map(function (x, k) { var pc = Math.round(x[1] / (g.n || 1) * 100); return '<div class="fr-row' + (k ? '' : ' top') + '"><span class="fr-lb" title="' + esc(x[0]) + '">' + esc(x[0]) + '</span><span class="fr-tr"><i style="width:' + pc + '%"></i></span><span class="fr-pc">' + pc + '% <small>(' + x[1] + ')</small></span></div>'; }).join('') + '</div>';
      var l = all[i] || g.l;
      return '<div class="fr-card">' + head + '<div class="fr-list"' + (all[i] ? ' tabindex="0" role="region" aria-label="' + esc(q.q) + '"' : '') + '>' + (g.n ? l.map(function (v) { return '<div>' + val(v) + '</div>'; }).join('') + (all[i] ? (g.n > l.length ? '<div class="fr-mut">' + esc(L.top.replace('%s', l.length).replace('%s', g.n)) + '</div>' : '') : g.n > l.length ? '<button type="button" class="link text-xs fr-all" data-all="' + i + '">' + esc(L.all.replace('%s', g.n)) + '</button>' : '') : '<div class="fr-mut">' + esc(L.empty) + '</div>') + '</div></div>';
    }).join('') + '</div>';
  }
  function none() { return '<div class="fr-mut fr-pad">' + esc(L.none) + '</div>'; }
  function acts(del, r) { var b = function (a, l, c) { return '<button type="button" class="fs-btn' + (c || '') + '" data-act="' + a + '">' + esc(l) + '</button>'; };
    return del ? b('r_restore', L.res) + (D.mgr ? b('r_purge', L.purge, ' fr-red') : '') : (!r || !r.done ? b('r_done', L.done) : '') + (!r || r.done ? b('r_undone', L.undone) : '') + (!r || r.add ? b('r_lead', L.add) : '') + b('r_del', L.del, ' fr-red'); }
  var BD = function (r) { return r.done ? '<span class="badge fr-ok">' + esc(L.done) + '</span>' : ''; };
  function one() {
    if (!R.length) return none(); if (idx >= R.length) idx = R.length - 1; var r = R[idx];
    return '<div class="fr-nav"><button type="button" class="fs-btn" data-p="-1"' + (idx ? '' : ' disabled') + '>' + AP + esc(L.prev) + '</button><span><b>' + (idx + 1) + '</b> ' + esc(L.of) + ' ' + total + '</span><button type="button" class="fs-btn" data-p="1"' + (idx < R.length - 1 || more ? '' : ' disabled') + '>' + esc(L.next) + AN + '</button></div>' +
      '<div class="fr-card fr-one"><div class="fr-meta"><span>' + esc(r.at) + ' ' + BD(r) + '</span>' + (r.lead ? '<a class="fs-btn" href="' + esc(r.lead) + '">' + esc(L.lead) + '</a>' : '') + '</div>' +
      cols.map(function (k) { var v = r.a[k]; return '<div class="fr-qa"><small>' + esc(k) + '</small><div>' + (v != null && String(v) !== '' ? val(v) : '<span class="fr-mut">' + esc(L.empty) + '</span>') + '</div></div>'; }).join('') + '<div class="fr-acts" data-ids="' + r.id + '">' + acts(st.value === 'del', r) + '</div></div>';
  }
  function tbl() {
    if (!R.length) return none(); var on = R.every(function (r) { return sel[r.id]; });
    return '<div class="fr-tbl" tabindex="0" role="region" aria-label="' + esc(L.resp) + '"><table data-no-search><thead><tr><th scope="col" class="fr-ck"><label><input type="checkbox" data-sa' + (on ? ' checked' : '') + ' aria-label="' + esc(L.allp) + '"></label></th><th scope="col">#</th><th scope="col">' + esc(L.date) + '</th>' + cols.map(function (c) { return '<th scope="col">' + esc(c) + '</th>'; }).join('') + '<th scope="col"></th></tr></thead><tbody>' +
      R.map(function (r, i) { var no = total - i; return '<tr data-i="' + i + '"><td class="fr-ck"><label><input type="checkbox" data-s="' + r.id + '"' + (sel[r.id] ? ' checked' : '') + ' aria-label="' + esc(L.one.replace('%s', no)) + '"></label></td><td class="fr-mut"><button type="button" class="link" data-open="' + i + '" aria-label="' + esc(L.open) + ' ' + no + '">' + no + '</button></td><td class="fr-d">' + esc(r.at) + ' ' + BD(r) + '</td>' + cols.map(function (c) { return '<td>' + val(r.a[c]) + '</td>'; }).join('') + '<td>' + (r.lead ? '<a href="' + esc(r.lead) + '" class="fr-file">' + esc(L.lead) + '</a>' : '') + '</td></tr>'; }).join('') + '</tbody></table></div>';
  }
  var bulk = $('fr-bulk'); function picked() { return R.filter(function (r) { return sel[r.id]; }).map(function (r) { return r.id; }); }
  function bar() { var n = mode === 'tbl' ? picked().length : 0; bulk.hidden = !n; if (n) { $('fr-bn').textContent = L.sel.replace('%s', n); bulk.lastElementChild.innerHTML = acts(st.value === 'del'); } }
  function draw() {
    view.setAttribute('aria-busy', state === 'load' ? 'true' : 'false'); $('fr-info').textContent = state === 'ok' ? L.found.replace('%s', total) : '';
    if (state !== 'ok') view.innerHTML = '<div class="fr-mut fr-pad">' + esc(state === 'load' ? L.load : L.fail) + (state === 'err' ? ' <button type="button" class="btn-ghost" data-retry>' + esc(L.retry) + '</button>' : '') + '</div>';
    else view.innerHTML = mode === 'sum' ? sum() : mode === 'one' ? one() : tbl();
    $('fr-mw').hidden = state !== 'ok' || mode === 'sum' || !more; $('fr-mn').textContent = L.shown.replace('%s', R.length).replace('%s', total); bar();
  }
  function setMode(m) { mode = m; document.querySelectorAll('#fr-seg button').forEach(function (x) { var on = x.dataset.v === m; x.classList.toggle('on', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); }); draw(); }
  function send(a, ids) { var fd = new FormData(); fd.append('_csrf', document.querySelector('#fm-ed [name=_csrf]').value); fd.append('_ajax', '1'); fd.append('action', a); fd.append('id', D.id); fd.append('ids', ids.join(',')); return fetch(location.href.split('#')[0], { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }); }
  function act(a, ids, btn) {
    var go = function () { btn.disabled = true; send(a, ids).then(function (j) { btn.disabled = false; if (!j.ok) { fxToast(j.error || L.fail, 'error'); return; }
        var t = fxToast(j.message, 'success'); if (a === 'r_del' && t) { var u = document.createElement('button'); u.type = 'button'; u.className = 'underline font-semibold ms-2'; u.textContent = L.undo; u.onclick = function () { u.disabled = true; send('r_restore', ids).then(function (k) { fxToast(k.ok ? k.message : k.error || L.fail, k.ok ? 'success' : 'error'); if (k.ok) load(); }).catch(function () { u.disabled = false; fxToast(L.fail, 'error'); }); }; t.appendChild(u); }
        var at = idx, s0 = sel; if ((a === 'r_done' || a === 'r_undone') && !st.value) { R.forEach(function (r) { if (ids.indexOf(r.id) > -1) r.done = a === 'r_done' ? 1 : 0; }); sel = {}; draw(); return; }
        load(); idx = at; sel = a === 'r_lead' ? s0 : {}; }).catch(function () { btn.disabled = false; fxToast(L.fail, 'error'); }); };
    if (a === 'r_del' || a === 'r_purge') fxAsk((a === 'r_del' ? L.delQ : L.purQ).replace('%s', ids.length), { danger: true, ok: a === 'r_del' ? L.del : L.purge }).then(function (ok) { if (ok) go(); }); else go();
  }
  $('fr-seg').addEventListener('click', function (e) { var b = e.target.closest('[data-v]'); if (b) setMode(b.dataset.v); });
  var tm; qi.addEventListener('input', function () { clearTimeout(tm); tm = setTimeout(load, 350); }); [st, df, dt].forEach(function (x) { x.addEventListener('change', load); });
  $('fm-res').addEventListener('keydown', function (e) { if (e.key === 'Enter' && /^input$/i.test(e.target.tagName)) e.preventDefault(); });
  document.addEventListener('click', function (e) { var b = e.target.closest('#fr-view [data-act],#fr-bulk [data-act]'); if (!b) return; var h = b.closest('[data-ids]'); act(b.dataset.act, h ? [+h.dataset.ids] : picked(), b); });
  view.addEventListener('change', function (e) { var c = e.target; if (c.hasAttribute('data-sa')) { R.forEach(function (r) { if (c.checked) sel[r.id] = 1; else delete sel[r.id]; }); view.querySelectorAll('[data-s]').forEach(function (x) { x.checked = c.checked; }); } else if (c.dataset.s) { if (c.checked) sel[c.dataset.s] = 1; else delete sel[c.dataset.s]; view.querySelector('[data-sa]').checked = R.every(function (r) { return sel[r.id]; }); } bar(); });
  view.addEventListener('click', function (e) { var b = e.target.closest('[data-retry]'); if (b) { load(); return; }
    if ((b = e.target.closest('[data-p]'))) { var d = +b.dataset.p, fin = function () { var nb = view.querySelector('[data-p="' + d + '"]'); if (nb && !nb.disabled) nb.focus(); }; if (d > 0 && idx === R.length - 1 && more) { b.disabled = true; older(function () { if (idx < R.length - 1) idx++; }).then(fin); return; } idx += d; draw(); fin(); return; }
    if ((b = e.target.closest('[data-all]'))) { var i = +b.dataset.all, my = turn; b.disabled = true; get('ans&i=' + i + flt()).then(function (j) { if (my !== turn) return; all[i] = j.q[0].l; draw(); }).catch(function () { b.disabled = false; fxToast(L.fail, 'error'); }); return; }
    var tr = e.target.closest('tr[data-i]'); if (tr && !e.target.closest('a,.fr-ck')) { idx = +tr.dataset.i; setMode('one'); } });
  document.addEventListener('keydown', function (e) { if (mode !== 'one' || $('fm-res').hidden || e.altKey || e.ctrlKey || e.metaKey || document.querySelector('dialog[open]') || /input|textarea|select/i.test(e.target.tagName) || (e.target.closest && e.target.closest('[role=tablist]'))) return; var d = e.key === 'ArrowLeft' ? 1 : e.key === 'ArrowRight' ? -1 : 0; if (!d) return; if (!RTL) d = -d; var n = view.querySelector('[data-p="' + d + '"]'); if (n && !n.disabled) n.click(); });
  $('fr-more').addEventListener('click', function () { older(); });
  var opened = false, open1 = function () { if (!opened) { opened = true; load(); } }; document.addEventListener('fr-open', open1); if (window.frOpen) open1();
})();
