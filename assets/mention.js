/* المنشن داخل مربع: اسم الزميل يصير وحدة واحدة تُحذف بضغطة. الحقل الأصلي يبقى مكانه بقيمة نصية «@الاسم»، فلا يتغير ما يُرسل */
(function () {
  function mk(t, c, x) { var n = document.createElement(t); if (c) n.className = c; if (x != null) n.textContent = x; return n; }
  function ini(n) { return n.trim().split(/\s+/).slice(0, 2).map(function (w) { return w.charAt(0); }).join('').toUpperCase(); }
  function esc(s) { return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }
  function chip(n) { var c = mk('span', 'mt-c', '@' + n); c.contentEditable = 'false'; c.dataset.mt = n; c.dir = 'auto'; return c; }
  /** نص إلى عقد: كل «@اسم زميل» مربع. الاسم الأطول أولًا */
  function nodes(text, ppl) { var f = document.createDocumentFragment(), l = ppl.slice().sort(function (a, b) { return b.length - a.length; }), i = 0; if (!l.length) { f.append(text); return f; }
    text.replace(new RegExp('@(' + l.map(esc).join('|') + ')(?![\\p{L}\\d_])', 'gu'), function (m, n, at) { f.append(text.slice(i, at), chip(n)); i = at + m.length; return m; }); f.append(text.slice(i)); return f; }
  function read(n) { var o = ''; [].forEach.call(n.childNodes, function (c) { if (c.nodeType === 3) o += c.data; else if (c.nodeType !== 1) return; else if (c.dataset.mt) o += '@' + c.dataset.mt; else if (c.tagName === 'BR') o += '\n'; else o += (o && /^(DIV|P)$/.test(c.tagName) ? '\n' : '') + read(c); }); return o; }

  /** يحوّل حقلًا إلى محرّر. ppl أسماء الزملاء، وenter ما يحدث عند Enter في حقل السطر الواحد */
  window.mentionBox = function (ta, ppl, enter) {
    ppl = ppl.map(function (n) { return n.trim(); }).filter(Boolean); var one = ta.tagName === 'INPUT', max = ta.maxLength > 0 ? ta.maxLength : 5000, w = mk('div', 'mt-w'), ed = mk('div', 'mt-e' + (one ? ' one' : '')), pop = mk('div', 'mt-p'), hit = null, sel = 0, seen = '', P = Object.getOwnPropertyDescriptor(Object.getPrototypeOf(ta), 'value');
    ed.contentEditable = 'true'; ed.dir = 'auto'; ed.setAttribute('role', 'textbox'); if (!one) ed.setAttribute('aria-multiline', 'true'); ed.setAttribute('aria-label', ta.getAttribute('aria-label') || ta.placeholder); ed.dataset.ph = ta.placeholder; if (ta.dataset.fk) { ed.dataset.fk = ta.dataset.fk; ta.removeAttribute('data-fk'); }
    pop.hidden = true; pop.id = 'mt' + Math.random().toString(36).slice(2, 8); pop.setAttribute('role', 'listbox'); ed.setAttribute('aria-controls', pop.id); ed.setAttribute('aria-autocomplete', 'list');
    ta.before(w); w.append(ed, pop, ta); ta.hidden = true;
    function val() { return read(ed).replace(/\u00a0/g, ' ').replace(/\n$/, ''); }
    function show() { ed.classList.toggle('mt', !seen.trim()); }
    function set(v) { P.set.call(ta, v); seen = P.get.call(ta); ed.textContent = ''; ed.append(nodes(seen, ppl)); show(); shut(); }
    Object.defineProperty(ta, 'value', { configurable: true, get: function () { return P.get.call(ta); }, set: set }); ta.focus = function () { ed.focus(); };
    function end() { var r = document.createRange(), s = getSelection(); r.selectNodeContents(ed); r.collapse(false); s.removeAllRanges(); s.addRange(r); }
    function shut() { pop.hidden = true; hit = null; ed.removeAttribute('aria-activedescendant'); }
    function mark() { [].forEach.call(pop.children, function (b, i) { b.setAttribute('aria-selected', i === sel ? 'true' : 'false'); if (i === sel) { b.scrollIntoView({ block: 'nearest' }); ed.setAttribute('aria-activedescendant', b.id); } }); }
    function look() { var s = getSelection(), n = s.anchorNode, m; if (!s.isCollapsed || !n || n.nodeType !== 3 || !ed.contains(n) || !(m = /(^|\s)@([^@\n]{0,40})$/.exec(n.data.slice(0, s.anchorOffset).replace(/\u00a0/g, ' ')))) return shut();
      var q = m[2].toLowerCase(), has = [].map.call(ed.querySelectorAll('[data-mt]'), function (c) { return c.dataset.mt; }), l = ppl.filter(function (x) { var y = x.toLowerCase(); return has.indexOf(x) < 0 && (y.indexOf(q) === 0 || y.split(/\s+/).some(function (z) { return z.indexOf(q) === 0; })); }).slice(0, 8); if (!l.length) return shut();
      hit = { n: n, a: s.anchorOffset - m[2].length - 1, z: s.anchorOffset }; sel = 0; pop.textContent = ''; l.forEach(function (x, i) { var b = mk('button', ''), a = mk('i', '', ini(x)); b.type = 'button'; b.id = pop.id + i; b.tabIndex = -1; b.setAttribute('role', 'option'); a.setAttribute('aria-hidden', 'true'); a.style.setProperty('--h', [].reduce.call(x, function (h, c) { return (h * 31 + c.charCodeAt(0)) % 360; }, 7)); b.append(a, mk('span', '', x)); b.dataset.n = x; pop.append(b); });
      pop.hidden = false; var r = document.createRange(); r.setStart(n, hit.a); r.setEnd(n, hit.a + 1); var c = r.getBoundingClientRect(), o = w.getBoundingClientRect(); pop.style.top = c.bottom - o.top + 6 + 'px'; pop.style.left = Math.max(0, Math.min(o.width - pop.offsetWidth, (getComputedStyle(w).direction === 'rtl' ? c.right - pop.offsetWidth : c.left) - o.left)) + 'px'; mark(); }
    function put(n) { if (!hit) return; var r = document.createRange(), c = chip(n), sp = document.createTextNode('\u00a0'), s = getSelection(); r.setStart(hit.n, hit.a); r.setEnd(hit.n, hit.z); r.deleteContents(); r.insertNode(sp); r.insertNode(c); ed.focus(); r = document.createRange(); r.setStart(sp, 1); r.collapse(true); s.removeAllRanges(); s.addRange(r); shut(); sync(); }
    function sync() { var v = val(); if (v.length > max) { set(v.slice(0, max)); end(); } else { P.set.call(ta, v); seen = v; show(); } ta.dispatchEvent(new Event('input', { bubbles: true })); }
    ed.addEventListener('input', function (e) { e.stopPropagation(); sync(); look(); });
    ed.addEventListener('paste', function (e) { e.preventDefault(); var t = (e.clipboardData.getData('text/plain') || '').replace(/\r/g, ''); document.execCommand('insertText', false, one ? t.replace(/\n+/g, ' ') : t); });
    ed.addEventListener('drop', function (e) { e.preventDefault(); });
    ed.addEventListener('keydown', function (e) { if (e.isComposing) return;
      if (!pop.hidden) { var n = pop.children.length; if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); sel = (sel + (e.key === 'ArrowDown' ? 1 : n - 1)) % n; return mark(); } if ((e.key === 'Enter' && !e.ctrlKey && !e.metaKey) || e.key === 'Tab') { e.preventDefault(); e.stopPropagation(); return put(pop.children[sel].dataset.n); } if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); return shut(); } }
      if (e.key === 'Enter' && (one || e.ctrlKey || e.metaKey)) { e.preventDefault(); if (enter) enter(); else if (ta.form) ta.form.requestSubmit(); } });
    ed.addEventListener('keyup', function (e) { if (/^(Arrow(Left|Right)|Home|End)$/.test(e.key)) look(); }); ed.addEventListener('blur', shut);
    ed.addEventListener('focus', function () { if (!getSelection().anchorNode || !ed.contains(getSelection().anchorNode)) end(); });
    pop.addEventListener('mousedown', function (e) { e.preventDefault(); }); pop.addEventListener('click', function (e) { var b = e.target.closest('button'); if (b) put(b.dataset.n); });
    set(P.get.call(ta)); return ed;
  };
  /** ملاحظة محفوظة بصيغة HTML، والأسماء في مربعاتها */
  window.mentionHtml = function (text, ppl) { var d = mk('div'); d.append(nodes(text, ppl.map(function (n) { return n.trim(); }).filter(Boolean))); [].forEach.call(d.children, function (c) { c.removeAttribute('contenteditable'); c.removeAttribute('data-mt'); }); return d.innerHTML; };
})();
