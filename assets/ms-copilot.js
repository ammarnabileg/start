/* Copilot داخل النافذة الجانبية. المحادثة في sessionStorage لهذا التبويب فقط، ولصاحبها فقط، وتُمسح عند الخروج */
window.msCopilot = function (W, reload) {
  var T = JSON.parse(W.querySelector('#mcp-j').textContent), L = W.querySelector('.mcp-l'), F = W.querySelector('.mcp-f'), conv = '', busy = false, OFF = W.querySelector('[data-mc-off]'), K = 'cp-ms', H = [];
  function keep() { var h = H.slice(-20); while (h.length) try { sessionStorage.setItem(K, JSON.stringify({ u: T.uid, c: conv, h: h })); return; } catch (e) { h.shift(); } /* امتلأ المخزن: يُحذف الأقدم */ try { sessionStorage.removeItem(K); } catch (e) {} }
  function dirOf(s) { return (s.match(/[\u0600-\u06ff]/g) || []).length > (s.match(/[a-z]/gi) || []).length / 2 ? 'rtl' : 'ltr'; }
  function say(m, k) { if (window.fxToast) fxToast(m, k); }
  function post(d, sig) { var f = new FormData(); for (var k in d) f.append(k, d[k]); return fetch(W.dataset.u, { method: 'POST', body: f, signal: sig, headers: { Accept: 'application/json', 'X-CSRF-Token': T.csrf, 'X-WS-ID': T.ws } }).then(function (r) { return r.json(); }).catch(function (e) { return { error: T.err, stop: e && e.name === 'AbortError' }; }); }
  function el(t, c, x) { var e = document.createElement(t); if (c) e.className = c; if (x != null) e.textContent = x; return e; }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function inl(s) { // يُهرّب النص أولًا، ثم يُسمح بتنسيقات محدودة وروابط https فقط
    return esc(s).split(/(`[^`]+`)/).map(function (p, i) {
      if (i % 2) return '<code dir="ltr">' + p.slice(1, -1) + '</code>';
      return p.split(/(\[[^\]]+\]\(https:\/\/[^\s)]+\))/).map(function (q, j) { var m = j % 2 && /^\[([^\]]+)\]\((.+)\)$/.exec(q); return m ? '<a href="' + m[2] + '" target="_blank" rel="noopener noreferrer">' + m[1] + '</a>' : q.replace(/\*\*(.+?)\*\*/g, '<b>$1</b>'); }).join('');
    }).join('');
  }
  function md(s) {
    var h = '', li = '', tb = []; function end() { if (li) { h += '</' + li + '>'; li = ''; } if (tb.length) { h += '<div class="mcp-t"><table>' + tb.map(function (r, i) { return '<tr>' + r.map(function (c) { var k = i ? 'td' : 'th'; return '<' + k + '>' + inl(c) + '</' + k + '>'; }).join('') + '</tr>'; }).join('') + '</table></div>'; tb = []; } }
    String(s).split(/\r?\n/).forEach(function (l) {
      var m; l = l.trim();
      if (/^\|.*\|$/.test(l)) { if (li) end(); if (!/^[|\s:-]+$/.test(l)) tb.push(l.slice(1, -1).split('|').map(function (x) { return x.trim(); })); return; }
      if ((m = /^([-*•]|\d+[.)])\s+(.*)/.exec(l))) { var k = /\d/.test(m[1]) ? 'ol' : 'ul'; if (li !== k) { end(); h += '<' + k + (k === 'ol' ? ' start="' + parseInt(m[1], 10) + '"' : '') + '>'; li = k; } h += '<li>' + inl(m[2]) + '</li>'; return; }
      if (!l) { if (tb.length) end(); return; } end(); if (/^(-{3,}|\*{3,})$/.test(l)) return;
      h += (m = /^#{1,6}\s+(.*)/.exec(l)) ? '<h3>' + inl(m[1].replace(/\*\*/g, '')) + '</h3>' : '<p>' + inl(l) + '</p>';
    }); end(); return h;
  }
  function add(e) { var x = L.querySelector('.mcp-e'); if (x) x.hidden = true; L.appendChild(e); L.scrollTop = L.scrollHeight; }
  function ask(q, web) {
    if (busy || !q) return; busy = true; var B = F.querySelector('button'), ac = window.AbortController ? new AbortController() : null; if (X.value.trim() === q) X.value = ''; // الزر نفسه يصير «إيقاف» أثناء الانتظار
    if (ac) { B.type = 'button'; B.textContent = T.stop; B.className = 'btn-ghost'; B.onclick = function () { ac.abort(); }; } else B.disabled = true;
    var u = el('div', 'mcp-q'); u.dir = 'auto'; u.textContent = q; add(u); var a = el('div', 'mcp-a'), w = el('p', 'mcp-w', T.wait); w.setAttribute('role', 'status'); a.appendChild(w); add(a);
    var d = { action: 'ask', q: q, conv: conv }; if (web) d.web = 1;
    post(d, ac ? ac.signal : undefined).then(function (j) {
      busy = false; B.disabled = false; B.onclick = null; B.className = 'btn-primary'; B.textContent = T.send; setTimeout(function () { B.type = 'submit'; }, 0); a.textContent = '';
      if (!j.ok && !X.value.trim()) X.value = q; // يبقى السؤال لتعدّله
      if (j.stop) { a.remove(); u.remove(); if (!L.querySelector('.mcp-q')) L.querySelector('.mcp-e').hidden = false; X.focus(); return; }
      if (!j.ok) { a.appendChild(why(j, function () { if (busy) return; a.remove(); u.remove(); ask(q, web); })); L.scrollTop = L.scrollHeight; return; }
      conv = j.conv; H.push([q, j.text, j.src]); keep(); reply(a, j); L.scrollTop = u.offsetTop - L.offsetTop - 12;
    });
  }
  function why(j, again) { // بطاقة السبب: ما حدث، ولماذا، وما الحل
    var k = el('section', 'mcp-y'), d = el('dl'), b = el('div', 'mcp-yb'); k.setAttribute('role', 'alert'); k.appendChild(el('h3', '', T.we));
    function row(t, x) { d.appendChild(el('dt', '', t)); var v = el('dd', '', x); v.dir = 'auto'; d.appendChild(v); }
    row(T.wr, j.error || T.err); if (j.lic) { row(T.wn, j.lic.length ? j.lic.join(document.documentElement.lang === 'ar' ? '، ' : ', ') : T.w0); row(T.wd, T.wl); }
    k.appendChild(d); if (j.lic) { var m = el('button', 'btn-primary', T.wc); m.type = 'button'; m.onclick = function () { copy(T.wm, T.wcd); }; b.appendChild(m); }
    var r = el('button', 'btn-ghost', T.again); r.type = 'button'; r.onclick = again; b.appendChild(r); k.appendChild(b); return k;
  }
  function reply(a, j) {
      var b = el('div', 'mcp-m'); b.dir = dirOf(j.text); b.innerHTML = md(j.text); a.appendChild(b);
      if (j.src.length) { var s = el('div', 'mcp-s'); s.appendChild(el('b', '', T.src)); j.src.forEach(function (x) { var k = el('a', '', x.t); k.href = x.u; k.target = '_blank'; k.rel = 'noopener noreferrer'; k.dir = 'auto'; s.appendChild(k); }); a.appendChild(s); }
      var c = el('button', 'btn-ghost', T.copy); c.type = 'button'; c.onclick = function () { copy(b.innerText, T.copied); }; a.appendChild(c);
  }
  function copy(x, m) { var ok = function () { say(m, 'success'); }; if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(x).then(ok, function () { say(T.err, 'error'); }); else { var t = el('textarea'); t.value = x; document.body.appendChild(t); t.select(); var y = false; try { y = document.execCommand('copy'); } catch (e) {} t.remove(); if (y) ok(); else say(T.err, 'error'); } }
  function sure(m, b, d) { return window.fxAsk ? fxAsk(m, { ok: b, danger: d }) : Promise.resolve(false); }
  W.addEventListener('click', function (e) {
    var s = e.target.closest('[data-mc-s]'), c = e.target.closest('[data-mc-copy]'), l = e.target.closest('[data-mc-link]');
    if (s) ask(s.textContent.trim(), false); if (c) copy(c.dataset.mcCopy, T.lc);
    var o = e.target.closest('[data-mc-on]');
    if (o) { o.disabled = true; var sl = W.querySelector('.mcp-em'), er = W.querySelector('.mcp-er'); er.hidden = true; post({ action: 'on', em: sl ? sl.value : '' }).then(function (j) { if (j.ok) return reload(); o.disabled = false; er.textContent = j.error || T.err; er.hidden = false; if (j.need === 1) W.querySelector('.mcp-set details').open = true; if (j.need === 2) W.querySelector('.mcp-er+[data-mc-link]').hidden = false; }); }
    if (l) { l.disabled = true; post({ action: 'link' }).then(function (j) { if (j.url) location.href = j.url; else { l.disabled = false; say(j.error || T.err, 'error'); } }); }
  });
  if (OFF) OFF.onclick = function () { sure(T.off, T.offb, true).then(function (y) { if (y) post({ action: 'unlink' }).then(function (j) { if (j.ok) { H = []; keep(); reload(); } else say(j.error || T.err, 'error'); }); }); };
  if (!F) return {}; var X = F.querySelector('textarea');
  try { var o = JSON.parse(sessionStorage.getItem(K) || 'null'); if (o && o.u === T.uid) { conv = o.c; H = o.h; H.forEach(function (x) { var u = el('div', 'mcp-q', x[0]); u.dir = 'auto'; add(u); var a = el('div', 'mcp-a'); reply(a, { text: x[1], src: x[2] }); add(a); }); } else if (o) sessionStorage.removeItem(K); } catch (e) {}
  F.addEventListener('submit', function (e) { e.preventDefault(); e.stopPropagation(); var q = X.value.trim(); if (busy || !q) return; X.value = ''; ask(q, F.web.checked); });
  X.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); F.requestSubmit(); } });
  return {
    fresh: function () { if (busy) return; if (!L.querySelector('.mcp-q')) return X.focus(); sure(T.new, T.newb).then(function (y) { if (!y || busy) return; conv = ''; H = []; keep(); L.querySelectorAll('.mcp-q,.mcp-a').forEach(function (x) { x.remove(); }); L.querySelector('.mcp-e').hidden = false; X.focus(); }); },
    fill: function (q) { X.value = String(q).slice(0, 4000); X.focus(); }, // لا يُرسل قبل ضغط المستخدم
    focus: function () { X.focus(); }
  };
};
document.addEventListener('submit', function (e) { if (/logout/.test(e.target.getAttribute('action') || '')) try { sessionStorage.removeItem('cp-ms'); } catch (x) {} }, true);
