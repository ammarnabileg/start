/* صفحة تحديث بيانات المورد: الخدمات مربعات تُضاف وتُحذف. بلا سكربت يبقى الحقل نصًا، كل خدمة في سطر */
(function () {
  [].forEach.call(document.querySelectorAll('[data-tags]'), function (l) {
    var ta = l.querySelector('textarea'), box = document.createElement('div'), inp = document.createElement('input'), list = ta.value.split('\n').map(function (x) { return x.trim(); }).filter(Boolean);
    box.className = 'tgs'; inp.type = 'text'; inp.dir = 'auto'; inp.maxLength = 80; inp.placeholder = l.dataset.add; inp.setAttribute('aria-label', l.dataset.add);
    function draw() { [].slice.call(box.querySelectorAll('span')).forEach(function (s) { s.remove(); }); list.forEach(function (x, i) { var s = document.createElement('span'), t = document.createElement('bdi'), b = document.createElement('button'); t.textContent = x; b.type = 'button'; b.textContent = '\u00d7'; b.setAttribute('aria-label', l.dataset.del.replace('%s', function () { return x; })); b.onclick = function (e) { e.preventDefault(); list.splice(i, 1); draw(); inp.focus(); }; s.append(t, b); box.insertBefore(s, inp); }); ta.value = list.join('\n'); }
    var all = [], sug = [], at = -1, pop = document.createElement('div'); try { all = JSON.parse(l.dataset.list || '[]'); } catch (e) { all = []; }
    pop.className = 'tgp'; pop.id = 'tgp'; pop.setAttribute('role', 'listbox'); pop.setAttribute('aria-label', l.dataset.lbl || ''); pop.hidden = true;
    inp.setAttribute('role', 'combobox'); inp.setAttribute('aria-autocomplete', 'list'); inp.setAttribute('aria-controls', 'tgp'); inp.setAttribute('aria-expanded', 'false'); inp.autocomplete = 'off';
    var low = function (x) { return x.toLowerCase(); }, has = function (n) { return list.some(function (y) { return low(y) === low(n); }); };
    function shut() { pop.hidden = true; at = -1; inp.setAttribute('aria-expanded', 'false'); inp.removeAttribute('aria-activedescendant'); }
    function mark(i) { at = i; [].forEach.call(pop.children, function (o, k) { o.setAttribute('aria-selected', String(k === i)); if (k === i) { inp.setAttribute('aria-activedescendant', o.id); o.scrollIntoView({ block: 'nearest' }); } }); }
    function show() {
      var q = inp.value.trim(), w = low(q).split(/\s+/).filter(Boolean), score = function (x) { var n = low(x[0]); return n.indexOf(low(q)) === 0 ? 0 : n.split(/[\s(&/-]+/).some(function (p) { return p.indexOf(w[0]) === 0; }) ? 1 : 2; };
      sug = all.filter(function (x) { var n = low(x[0] + ' ' + x[1]); return !has(x[0]) && w.every(function (p) { return n.indexOf(p) >= 0; }); }); if (w.length) sug.sort(function (a, b) { return score(a) - score(b); }); sug = sug.slice(0, 40);
      if (q && !has(q) && !all.some(function (x) { return low(x[0]) === low(q); })) sug.push([q, '', 1]);
      if (!sug.length) return shut(); pop.textContent = '';
      sug.forEach(function (x, i) { var o = document.createElement('div'), b = document.createElement('bdi'), s = document.createElement('small'); o.id = 'tgo' + i; o.setAttribute('role', 'option'); o.setAttribute('aria-selected', 'false'); b.textContent = x[2] ? l.dataset.new.replace('%s', function () { return x[0]; }) : x[0]; s.textContent = x[1]; if (x[2]) o.className = 'nw'; o.append(b, s); o.onmousedown = function (e) { e.preventDefault(); }; o.onclick = function (e) { e.preventDefault(); add(x[0]); inp.focus(); show(); }; pop.append(o); });
      pop.hidden = false; pop.scrollTop = 0; at = -1; inp.setAttribute('aria-expanded', 'true'); if (q) mark(0);
    }
    function add(v) { v.split(/[\n;]/).forEach(function (x) { x = x.trim().slice(0, 80); if (x && list.length < 60 && !list.some(function (y) { return y.toLowerCase() === x.toLowerCase(); })) list.push(x); }); inp.value = ''; draw(); }
    inp.addEventListener('keydown', function (e) { if (e.isComposing) return; if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && all.length) { e.preventDefault(); if (pop.hidden) return show(); mark((at + (e.key === 'ArrowDown' ? 1 : at < 0 ? 0 : -1) + sug.length) % sug.length); } else if (e.key === 'Escape' && !pop.hidden) { e.preventDefault(); shut(); } else if (e.key === 'Enter') { e.preventDefault(); var c = !pop.hidden && at >= 0 ? sug[at][0] : inp.value; add(c); shut(); } else if (e.key === 'Backspace' && !inp.value && list.length) { list.pop(); draw(); } });
    inp.addEventListener('paste', function (e) { var t = e.clipboardData.getData('text/plain'); if (/\n/.test(t)) { e.preventDefault(); add(t); } }); inp.addEventListener('blur', function () { if (pop.hidden || !sug.some(function (x) { return !x[2]; })) add(inp.value); shut(); }); inp.addEventListener('input', show); inp.addEventListener('focus', show); ta.form.addEventListener('submit', function () { add(inp.value); });
    box.append(inp); ta.hidden = true; ta.after(box); l.append(pop); draw();
  });
})();
