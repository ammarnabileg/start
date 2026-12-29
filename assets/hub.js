/* المصادر والإعدادات: قائمة أقسام ثابتة، والقسم المختار يُفتح بجوارها. أدوات الصفحة تُنقل إلى المحتوى، وصفحات الإعدادات ونماذج الإعلانات تُفتح داخله. */
(function () {
  var H = window.HUB, hub = document.getElementById('hub'), dr = document.getElementById('hub-dr'); if (!H || !hub || !dr) return; var T = H.T, HX = window.HubX || {};
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n, c) { return window.uic ? uic(n, c || 'w-5 h-5') : ''; }
  var store = document.getElementById('cap-grid'), ov = document.getElementById('cap-ov'), secs = {};
  H.tiles.forEach(function (t) { var s = !t.x && !t.u && document.getElementById(t.id); if (s) secs[t.id] = s; });
  if (ov) store.appendChild(ov);
  var tiles = [{ g: '_', id: 'ov', i: 'chart', n: T.ov, d: T.ovD, s: null }].concat(H.tiles), G = Object.assign({ _: '' }, H.G);
  var find = function (id) { return tiles.filter(function (x) { return x.id === id; })[0]; };
  dr.className = 'hub2-main'; dr.innerHTML = '<header class="hub2-h"><span class="hub-ic"></span><div class="min-w-0"><h2 tabindex="-1" style="font:inherit;outline:0"><b></b></h2><small></small></div></header><div class="hub-body"></div>';
  hub.className = 'hub2'; hub.innerHTML = '<nav class="hub2-nav" aria-label="' + esc(T.nav) + '"><label class="mk-search hub2-q"><input type="search" aria-label="' + esc(T.find) + '" placeholder="' + esc(T.find) + '"></label><p class="hub2-no text-xs text-ink-500" role="status"></p>' + Object.keys(G).map(function (g) { var ts = tiles.filter(function (t) { return t.g === g; }); if (!ts.length) return '';
    return (G[g] ? '<b class="hub2-gt">' + esc(G[g]) + '</b>' : '') + ts.map(function (t) { var inr = '<span class="hub-ic">' + ic(t.i, 'w-4 h-4') + '</span><span class="hub2-n">' + esc(t.n) + '</span>' + (t.m ? '<em>' + esc(t.m) + '</em>' : '');
      return t.go ? '<a class="hub2-i" href="' + esc(t.u) + '">' + inr + '</a>' : '<button type="button" class="hub2-i" data-t="' + esc(t.id) + '">' + inr + '</button>'; }).join(''); }).join('') + '</nav>';
  hub.appendChild(dr);
  // بحث في الأقسام باسمها ووصفها، بلا فرق بين أ وا وة وه
  var norm = function (s) { return String(s || '').toLowerCase().replace(/[\u064B-\u0652]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي'); }, qi = hub.querySelector('.hub2-q input'), its = [].slice.call(hub.querySelectorAll('.hub2-nav .hub2-i')), flat = []; Object.keys(G).forEach(function (g) { tiles.forEach(function (t) { if (t.g === g) flat.push(t); }); });
  its.forEach(function (b, i) { b._q = norm(flat[i].n + ' ' + flat[i].d); });
  qi.addEventListener('input', function (e) { e.stopPropagation(); var w = norm(qi.value).split(/\s+/).filter(Boolean), n = 0; its.forEach(function (b) { b.hidden = !w.every(function (x) { return b._q.indexOf(x) >= 0; }); if (!b.hidden) n++; });
    hub.querySelectorAll('.hub2-gt').forEach(function (h) { var x = h.nextElementSibling, any = false; while (x && x.classList.contains('hub2-i')) { if (!x.hidden) any = true; x = x.nextElementSibling; } h.hidden = !any; }); hub.querySelector('.hub2-no').textContent = n ? '' : T.noHit; });
  qi.addEventListener('keydown', function (e) { if (e.key !== 'Enter') return; e.preventDefault(); var b = its.filter(function (x) { return !x.hidden; })[0]; if (b && qi.value.trim()) b.click(); });
  var cur = null, ro = null, tmr = null;
  HX.mark = function (id, s) { var t = find(id), b = hub.querySelector('[data-t="' + id + '"] em'); if (!t || !b) return; t.s = s; if (window.HUB_ST && HUB_ST[id]) b.textContent = t.m = HUB_ST[id][s]; document.dispatchEvent(new CustomEvent('hub:mark')); };
  function frame(t, box) { box.innerHTML = '<div class="hub-load" role="status"><span class="ai-spin"></span></div><iframe src="' + esc(t.u) + '" title="' + esc(t.n) + '"></iframe>'; var fr = box.querySelector('iframe'), done = false;
    var fail = function () { if (done || !fr.isConnected) return; box.innerHTML = '<div class="ds-state ds-state--error"><div class="ds-state-title">' + esc(T.fail) + '</div><div class="ds-state-actions"><button type="button" class="btn-primary" data-retry>' + esc(T.retry) + '</button><a class="btn-ghost" target="_blank" rel="noopener" href="' + esc(t.u.replace(/([?&])embed=1&?/, '$1')) + '">' + esc(T.full) + '</a></div></div>'; box.querySelector('[data-retry]').onclick = function () { frame(t, box); }; };
    clearTimeout(tmr); tmr = setTimeout(fail, 25000); // كان مؤشر التحميل يبقى بلا نهاية إذا فشل القسم
    fr.addEventListener('load', function () { var d = null; try { d = fr.contentDocument; } catch (e) {} if (!d || !d.body || !d.body.childElementCount) return fail(); done = true; clearTimeout(tmr); var l = box.querySelector('.hub-load'); if (l) l.remove();
      var fit = function () { if (!fr.isConnected) return; var h = Math.max(420, d.body.scrollHeight + 24); if (Math.abs(h - (parseInt(fr.style.height, 10) || 0)) > 4) fr.style.height = h + 'px'; }; fit(); if (ro) ro.disconnect(); if (window.ResizeObserver) { ro = new ResizeObserver(fit); ro.observe(d.body); } }); }
  function show(id, push) { var t = find(id); if (!t || t.go) return; clearTimeout(tmr); if (ro) { ro.disconnect(); ro = null; }
    if (cur && secs[cur]) store.appendChild(secs[cur]); if (cur === 'ov' && ov) store.appendChild(ov); cur = id; HX.dirty = false;
    var old = dr.querySelector('.hub-body'), body = old.cloneNode(false); old.replaceWith(body); // محتوى جديد: لا تبقى مستمعات القسم السابق
    hub.querySelectorAll('.hub2-i').forEach(function (b) { var on = b.dataset.t === id; b.classList.toggle('on', on); if (on) b.setAttribute('aria-current', 'page'); else b.removeAttribute('aria-current'); if (on && innerWidth < 900) { var nv = b.parentNode, nr = nv.getBoundingClientRect(), br = b.getBoundingClientRect(); nv.scrollLeft += br.left + br.width / 2 - nr.left - nr.width / 2; } }); // القسم المفتوح يبقى ظاهرًا في شريط الأقسام على الجوال
    dr.querySelector('.hub2-h b').textContent = t.n; dr.querySelector('.hub2-h small').textContent = t.d || ''; dr.querySelector('.hub2-h .hub-ic').innerHTML = ic(t.i);
    if (id === 'ov') { if (ov) body.appendChild(ov); }
    else if (t.u) frame(t, body);
    else if (t.x && HX[id]) HX[id](body);
    else if (secs[id]) { body.appendChild(secs[id]); var h = secs[id].querySelector('h2'); if (h) h.classList.add('hidden'); if (window.HubE && HubE[id]) HubE[id](secs[id]); }
    if (push) { try { history.pushState(null, '', '#' + id); } catch (e) {} dr.querySelector('h2').focus({ preventScroll: true }); if (innerWidth < 900) dr.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth', block: 'start' }); } }
  function open(id, push) { if (id === cur) return; if (!HX.dirty) return show(id, push); var was = cur;
    fxAsk(HX.leave, {}).then(function (ok) { if (ok) show(id, push); else if (!push) try { history.pushState(null, '', '#' + was); } catch (e) {} }); }
  hub.addEventListener('click', function (e) { var b = e.target.closest('.hub2-nav [data-t]'); if (b) open(b.dataset.t, true); });
  // تغيير غير محفوظ في لوحة لها زر حفظ
  dr.addEventListener('input', function (e) { var f = e.target.closest('form,[data-b],[data-n]'); if (e.target.closest('.hub-body') && f && f.id !== 'wa-form' && f.id !== 'card-form' && !e.target.matches('[type=search]') && !(cur === 'wa' || cur === 'card' || cur === 'ov')) HX.dirty = true; });
  dr.addEventListener('change', function (e) { if (e.target.closest('[data-chips=hot]')) HX.dirty = true; });
  window.addEventListener('beforeunload', function (e) { if (HX.dirty) { e.preventDefault(); e.returnValue = ''; } });
  function fromHash(first) { var h = location.hash.slice(1), t = find(h); if (t && t.go) { if (first) location.replace(t.u); else location.href = t.u; return; } if (t) open(h, false); else if (first) show('ov', false); else if (!h) open('ov', false); }
  window.addEventListener('hashchange', function () { fromHash(false); }); window.addEventListener('popstate', function () { fromHash(false); });
  fromHash(true); if (!cur) show('ov', false);
})();
