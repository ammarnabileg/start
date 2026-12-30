/* صفحة تحديث بيانات المورد: الخدمات مربعات تُضاف وتُحذف. بلا سكربت يبقى الحقل نصًا، كل خدمة في سطر */
(function () {
  [].forEach.call(document.querySelectorAll('[data-tags]'), function (l) {
    var ta = l.querySelector('textarea'), box = document.createElement('div'), inp = document.createElement('input'), list = ta.value.split('\n').map(function (x) { return x.trim(); }).filter(Boolean);
    box.className = 'tgs'; inp.type = 'text'; inp.dir = 'auto'; inp.maxLength = 80; inp.placeholder = l.dataset.add; inp.setAttribute('aria-label', l.dataset.add);
    function draw() { [].slice.call(box.querySelectorAll('span')).forEach(function (s) { s.remove(); }); list.forEach(function (x, i) { var s = document.createElement('span'), t = document.createElement('bdi'), b = document.createElement('button'); t.textContent = x; b.type = 'button'; b.textContent = '\u00d7'; b.setAttribute('aria-label', l.dataset.del.replace('%s', function () { return x; })); b.onclick = function (e) { e.preventDefault(); list.splice(i, 1); draw(); inp.focus(); }; s.append(t, b); box.insertBefore(s, inp); }); ta.value = list.join('\n'); }
    function add(v) { v.split(/[\n;]/).forEach(function (x) { x = x.trim().slice(0, 80); if (x && list.length < 60 && !list.some(function (y) { return y.toLowerCase() === x.toLowerCase(); })) list.push(x); }); inp.value = ''; draw(); }
    inp.addEventListener('keydown', function (e) { if (e.isComposing) return; if (e.key === 'Enter') { e.preventDefault(); add(inp.value); } else if (e.key === 'Backspace' && !inp.value && list.length) { list.pop(); draw(); } });
    inp.addEventListener('paste', function (e) { var t = e.clipboardData.getData('text/plain'); if (/\n/.test(t)) { e.preventDefault(); add(t); } }); inp.addEventListener('blur', function () { add(inp.value); }); ta.form.addEventListener('submit', function () { add(inp.value); });
    box.append(inp); ta.hidden = true; ta.after(box); draw();
  });
})();
