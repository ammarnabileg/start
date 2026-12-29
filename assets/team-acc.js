/* صفحة الفريق: قائمة حسابات واحدة تُرسم عند الحاجة، وتغيير عدة أعضاء معًا */
(function () {
  var T = window.TMACC, d = document.getElementById('tm-acc'), bulk = document.getElementById('tm-bulk'); if (!T) return;
  function say(m) { if (window.fxToast) window.fxToast(m, 'error'); }
  function all(q, r) { return [].slice.call((r || document).querySelectorAll(q)); }
  function build(box) { var l = box.querySelector('[data-acclist]'); if (l.firstChild) return;
    T.l.forEach(function (a) { var x = document.createElement('label'), i = document.createElement('input'), s = document.createElement('span'); i.type = 'checkbox'; i.name = 'accs[]'; i.value = a[0]; s.textContent = a[2]; s.dir = 'auto'; x.appendChild(i); x.insertAdjacentHTML('beforeend', T.ic[a[1]] || ''); x.appendChild(s); l.appendChild(x); });
    box.querySelector('[data-accq]').hidden = T.l.length <= 8; }
  function mode(box, m) { var r = box.querySelector('[name=acc_mode][value=' + m + ']'); r.checked = true; if (m === 'some') build(box); box.querySelector('[data-some]').hidden = m !== 'some'; head(box); }
  function head(box) { var h = box.closest('[data-accd]'); if (!h) return; var some = box.querySelector('[name=acc_mode][value=some]').checked, n = all('[name="accs[]"]:checked', box).length; h.querySelector('[data-accn]').textContent = some ? T.n.replace('%s', n) : T.every; }
  document.addEventListener('change', function (e) { var b = e.target.closest && e.target.closest('[data-accbox]'); if (!b) return; if (e.target.name === 'acc_mode') mode(b, e.target.value); else head(b); });
  document.addEventListener('input', function (e) { if (!e.target.matches || !e.target.matches('[data-accq]')) return; var v = e.target.value.trim().toLowerCase(); all('label', e.target.parentNode).forEach(function (l) { l.style.display = !v || l.textContent.toLowerCase().indexOf(v) > -1 ? '' : 'none'; }); });
  // «حسابات محددة» بلا اختيار لا تُرسل: كانت تعني كل الحسابات
  document.addEventListener('submit', function (e) { var b = e.target.querySelector && e.target.querySelector('[data-accbox]'); if (b && b.querySelector('[name=acc_mode][value=some]').checked && !b.querySelector('[name="accs[]"]:checked')) { e.preventDefault(); e.stopImmediatePropagation(); say(T.pick); } }, true);

  function picked() { return all('[data-pick]:checked'); }
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-acc]'); if (!b || !d) return;
    var f = d.querySelector('form'), box = d.querySelector('[data-accbox]'), one = b.dataset.acc !== '', ids = one && b.dataset.ids ? b.dataset.ids.split(',') : [], p = picked();
    f.elements.action.value = one ? 'acc_perm' : 'bulk'; f.elements.user_id.value = b.dataset.acc; f.elements.uids.value = one ? '' : p.map(function (x) { return x.dataset.pick; }).join(',');
    document.getElementById('tm-acc-n').textContent = one ? b.dataset.n : T.many.replace('%s', p.length);
    build(box); var q = box.querySelector('[data-accq]'); q.value = ''; all('[data-acclist] label', box).forEach(function (l) { l.style.display = ''; });
    all('[name="accs[]"]', box).forEach(function (i) { i.checked = ids.indexOf(i.value) > -1; }); mode(box, ids.length ? 'some' : 'all'); d.showModal(); });
  if (d) d.querySelector('[data-x]').onclick = function () { d.close(); };

  if (!bulk) return;
  var ck = document.getElementById('tm-all'), act = document.getElementById('tm-bact'), rf = document.getElementById('tm-brf');
  function shown() { return all('[data-pick]:not(:disabled)').filter(function (x) { return x.closest('.tm-row').style.display !== 'none'; }); }
  function sync() { var n = picked().length, s = shown(), on = s.filter(function (x) { return x.checked; }).length; act.hidden = !n; document.getElementById('tm-bn').textContent = n ? T.many.replace('%s', n) : ''; ck.checked = s.length > 0 && on === s.length; ck.indeterminate = on > 0 && on < s.length; }
  // ما أخفاه البحث لا يبقى محددًا، فلا يتغير عضو لا يراه المدير
  function prune() { setTimeout(function () { picked().forEach(function (x) { if (x.closest('.tm-row').style.display === 'none') x.checked = false; }); sync(); }, 0); }
  document.addEventListener('change', function (e) { if (e.target.matches('[data-pick]')) sync(); if (e.target.id === 'tm-role' || e.target.id === 'tm-sort') prune(); });
  document.addEventListener('input', function (e) { if (e.target.id === 'tm-q') prune(); });
  ck.addEventListener('change', function () { var on = ck.checked; shown().forEach(function (x) { x.checked = on; }); sync(); });
  rf.elements.role.addEventListener('change', function () { var s = rf.elements.role, p = picked(); if (!s.value || !p.length) return; rf.elements.uids.value = p.map(function (x) { return x.dataset.pick; }).join(',');
    var m = T.role.replace('%1', p.length).replace('%2', s.options[s.selectedIndex].text) + '\n' + p.slice(0, 10).map(function (x) { return x.dataset.n; }).join(document.documentElement.lang === 'ar' ? '، ' : ', ') + (p.length > 10 ? '…' : '');
    window.fxAsk(m, { ok: T.go }).then(function (y) { if (y) rf.submit(); else s.value = ''; }); });
  sync();
})();
