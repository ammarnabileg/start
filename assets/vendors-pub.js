/* الموردون: رابط تحديث البيانات واعتماده، ومشاركة قائمة، ومورد من بطاقة عمل، والسحب للاتصال أو واتساب */
(function () {
  var V = window.VD, K = window.vdLs, W = V && V.PB, root = document.getElementById('vd'); if (!W || !K || !root) return;
  var esc = K.esc, post = K.post, seq = 0, cid = 0, ids = [], busy = false;
  function f(s, a) { return s.replace(/%(?:1\$)?s/, function () { return a; }); }
  function bdi(x) { return '<bdi dir="ltr">' + esc(x) + '</bdi>'; }
  var m = document.createElement('dialog'); m.className = 'db-d vp-d'; m.setAttribute('aria-labelledby', 'vp-t'); document.body.appendChild(m);
  function show(t, h) { m.innerHTML = '<div class="rq-dh"><h2 id="vp-t" dir="auto">' + esc(t) + '</h2><button type="button" class="rq-x" data-x aria-label="' + esc(W.close) + '">×</button></div><div class="db-b">' + h + '<p class="vp-er" role="alert" hidden></p></div>'; if (!m.open) m.showModal(); }
  function err(t) { var e = m.querySelector('.vp-er'); if (!e) return K.toast(t || W.err, 'error'); e.textContent = t || W.err; e.hidden = false; }
  function get(q) { return fetch(V.url + (V.url.indexOf('?') < 0 ? '?' : '&') + q, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) throw j; return j; }); }
  function send(o, ok) { if (busy) return; busy = true; var e = m.querySelector('.vp-er'); if (e) e.hidden = true; return post(o).then(function (j) { busy = false; if (j.ok) ok(j); else err(j.error); }, function () { busy = false; err(); }); }
  function days() { return '<label>' + esc(W.days) + '<select name="days">' + Object.keys(W.dn).map(function (d) { return '<option value="' + d + '"' + (d === '14' ? ' selected' : '') + '>' + esc(W.dn[d]) + '</option>'; }).join('') + '</select></label>'; }
  function link(l, t) { return '<div class="vp-l" data-l="' + l.id + '">' + (t ? '<b dir="auto">' + esc(l.t) + '</b><small>' + esc(f(W.shN, l.n)) + '</small>' : '') + (l.url ? '<input readonly dir="ltr" value="' + esc(l.url) + '" aria-label="' + esc(W.copy) + '">' : '') + '<small>' + (l.late ? esc(W.late) : esc(W.exp).replace('%s', bdi(l.exp))) + ' · ' + (l.seen ? esc(W.seen).replace('%s', bdi(l.seen)) : esc(W.unseen)) + '</small><div class="vp-b">' + (l.url ? '<button type="button" class="btn-ghost" data-copy>' + esc(W.copy) + '</button>' : '') + '<button type="button" class="link" data-stop="' + l.id + '">' + esc(W.stop) + '</button></div></div>'; }
  function gate(k, t) { return V.mng ? '<div class="vp-b"><button type="button" class="btn-primary" data-on="' + k + '">' + esc(t) + '</button></div>' : '<p>' + esc(W.off) + '</p>'; }
  function offAll(k) { return V.mng ? '<div class="vp-b"><button type="button" class="link" data-off="' + k + '">' + esc(W.stopAll) + '</button></div>' : ''; }

  /* رابط تحديث البيانات */
  function up(id) { cid = id; var me = ++seq; show(W.upB, '<div class="h-24 mk-sk"></div>'); get('ajax=pub&id=' + id).then(function (j) { if (me === seq && m.open) drawUp(j); }).catch(function (j) { if (me === seq && m.open) { m.querySelector('.mk-sk').remove(); err(j && j.error); } }); }
  function drawUp(j) { var w = j.wait, h = '';
    if (w) h += '<p>' + esc(W.wait).replace('%s', bdi(w.at)) + '</p>' + (w.d.length ? '<div class="db-tw"><table class="vp-t"><thead><tr><th>' + [W.f, W.now, W['new']].map(esc).join('</th><th>') + '</th></tr></thead><tbody>' + w.d.map(function (x) { return '<tr><td><label><input type="checkbox" checked value="' + x.k + '"> ' + esc(x.l) + '</label></td><td><bdi>' + (esc(x.old) || '—') + '</bdi></td><td><bdi>' + esc(x['new']) + '</bdi></td></tr>'; }).join('') + '</tbody></table></div>' : '<p>' + esc(W.same) + '</p>') + '<div class="vp-b">' + (w.d.length ? '<button type="button" class="btn-primary" data-dec="' + w.id + '">' + esc(W.ok) + '</button>' : '') + '<button type="button" class="btn-ghost" data-rej="' + w.id + '">' + esc(W.no) + '</button></div>';
    else if (!j.set.up) h += '<p>' + esc(W.upP) + '</p>' + gate('up', W.on);
    else h += '<p>' + esc(W.upP) + '</p>' + (j.link ? link(j.link) : '') + '<form class="vp-f" data-mk-up data-no-ajax>' + days() + '<button class="' + (j.link ? 'btn-ghost' : 'btn-primary') + '">' + esc(j.link ? W.again : W.make) + '</button></form>' + offAll('up');
    show(f(W.upH, j.name), h); }
  function decide(id, keys, msg) { send({ action: 'p_dec', id: id, keys: JSON.stringify(keys) }, function () { K.toast(msg); m.close(); if (keys.length) { if (+K.cur() === cid && K.dlg.open) K.refresh(); K.list.apply(); } }); }

  /* مشاركة قائمة */
  function share() { var me = ++seq; show(W.shH, '<div class="h-24 mk-sk"></div>'); get('ajax=pubs').then(function (j) { if (me === seq && m.open) drawSh(j); }).catch(function (j) { if (me === seq && m.open) { m.querySelector('.mk-sk').remove(); err(j && j.error); } }); }
  function drawSh(j) { show(W.shH, '<p>' + esc(W.shP) + '</p>' + (j.set.list ? '<form class="vp-f" data-mk-sh data-no-ajax><p><b>' + esc(f(W.shN, ids.length)) + '</b></p><label class="w">' + esc(W.shT) + '<input name="title" maxlength="160" required dir="auto"></label>' + days() + '<label class="c"><input type="checkbox" name="reach" value="1"> ' + esc(W.shR) + '</label><button class="btn-primary">' + esc(W.make) + '</button></form>' + lists(j.items) + offAll('list') : gate('list', W.onL))); }
  function lists(l) { return '<div id="vp-ls">' + (l.length ? '<h3>' + esc(W.shL) + '</h3>' + l.map(function (x) { return link(x, 1); }).join('') : '') + '</div>'; }

  /* مورد من بطاقة عمل: الصورة تُقرأ في المتصفح */
  function cardF(d) { return '<form class="vp-f" data-cd data-no-ajax>' + Object.keys(W.cd).map(function (k) { return '<label>' + esc(W.cd[k]) + '<input name="' + k + '" maxlength="' + (k === 'phone' ? 40 : 160) + '" dir="' + (/domain|email|phone/.test(k) ? 'ltr' : 'auto') + '" value="' + esc(d[k] || '') + '"></label>'; }).join('') + '<button class="btn-primary">' + esc(W.save) + '</button></form>'; }
  function card() { ++seq; show(W.cdB, '<p>' + esc(W.cdP) + '</p><label class="btn-primary vp-up">' + K.ic('camera', 'w-4 h-4') + esc(W.cdF) + '<input type="file" accept="image/*" capture="environment" class="sr-only"></label><p class="vp-st" role="status"></p>'); }
  function read(file) { if (!file) return; if (!/^image\//.test(file.type) || file.size > 15728640) return err(W.cdI); var me = ++seq, st = m.querySelector('.vp-st'); st.textContent = W.cdR; m.querySelector('.vp-er').hidden = true;
    Promise.resolve().then(function () { return window.extractText(file, function (p) { if (me === seq && st.isConnected) st.textContent = W.cdR + ' ' + Math.round(p * 100) + '%'; }); }).then(function (r) { return r.text.replace(/\s/g, '').length < 5 ? null : post({ action: 'p_card', text: r.text.slice(0, 4000) }); }).catch(function () { return null; }).then(function (j) { if (me !== seq || !m.open) return; show(W.cdH, '<p>' + esc(j && j.ok ? W.cdP : W.cdN) + '</p>' + cardF(j && j.ok ? j : {})); }); }
  function saveCard(fm) { var d = {}; [].forEach.call(fm.querySelectorAll('input'), function (i) { d[i.name] = i.value.trim(); }); var ppl = d.person && (d.email || d.phone);
    send({ action: 'save', id: 0, name: d.company, domain: d.domain, email: ppl ? '' : d.email, phone: ppl ? '' : d.phone, services: '[]', status: 'potential', kind: '' }, function (j) { var done = function (e) { m.close(); K.list.apply(); window.vdOpen(j.id); if (e) K.toast(f(W.half, e), 'error'); };
      if (!ppl) return done(); post({ action: 'contact', vendor_id: j.id, id: 0, name: d.person, title: d.title, email: d.email, phone: d.phone, linkedin: '' }).then(function (c) { done(c.ok ? '' : c.error); }, function () { done(W.err); }); }); }

  function copy(t) { var i = t.closest('.vp-l').querySelector('input'); i.select(); var ok = function () { K.toast(W.copied); }; if (navigator.clipboard) navigator.clipboard.writeText(i.value).then(ok, function () { if (document.execCommand('copy')) ok(); }); else if (document.execCommand('copy')) ok(); }
  m.addEventListener('close', function () { ++seq; });
  m.addEventListener('change', function (e) { if (e.target.type === 'file') read(e.target.files[0]); });
  m.addEventListener('click', function (e) { var t = e.target.closest('button'); if (!t) return; var d = t.dataset;
    if ('x' in d) m.close(); else if ('copy' in d) copy(t);
    else if (d.on || d.off) { var k = d.on || d.off; send({ action: 'p_set', k: k, on: d.on ? 1 : 0 }, function () { if (k === 'up') up(cid); else share(); }); }
    else if (d.stop) send({ action: 'p_stop', id: d.stop }, function () { K.toast(W.stopped); t.closest('.vp-l').remove(); });
    else if (d.rej) decide(d.rej, [], W.rej);
    else if (d.dec) { var ks = [].map.call(m.querySelectorAll('.vp-t input:checked'), function (i) { return i.value; }); if (ks.length) decide(d.dec, ks, W.done); else err(W.pick); } });
  m.addEventListener('submit', function (e) { e.preventDefault(); var fm = e.target;
    if (fm.matches('[data-mk-up]')) send({ action: 'p_up', id: cid, days: fm.days.value }, drawUp);
    else if (fm.matches('[data-mk-sh]')) send({ action: 'p_list', ids: ids.join(','), title: fm.title.value, days: fm.days.value, reach: fm.reach.checked ? 1 : 0 }, function (j) { document.getElementById('vp-ls').outerHTML = lists(j.items); fm.reset(); document.querySelector('#vp-ls input').focus(); });
    else if (fm.matches('[data-cd]')) saveCard(fm); });

  var bar0 = window.vdActsBar; if (V.edit && bar0) window.vdActsBar = function (j) { return bar0(j).replace(/<\/span>$/, '<button type="button" class="vf-a" data-vp-up>' + K.ic('pencil') + '<span>' + esc(W.upB) + '</span></button></span>'); };
  K.dlg.addEventListener('click', function (e) { if (e.target.closest('[data-vp-up]')) up(+K.cur()); });
  var cb = document.getElementById('vd-card'); if (cb) cb.addEventListener('click', card);
  var sb = document.getElementById('vd-share'); if (sb) sb.addEventListener('click', function () { var all = +root.querySelector('[data-mk-bar] [data-mk-nsel]').textContent.replace(/\D/g, ''); ids = [].slice.call(root.querySelectorAll('[data-mk-row] [data-mk-check]:checked')).map(function (c) { return c.closest('[data-mk-row]').dataset.id; }); if (!ids.length || ids.length > 100 || all > ids.length) return K.toast(W.shM, 'info'); share(); });

  /* السحب على الجوال: يمينًا للاتصال، ويسارًا لواتساب */
  var s = null, got = {};
  function reach(id) { return got[id] = got[id] || post({ action: 'get', id: id }).then(function (j) { if (!j.ok) throw 0; var v = j.v || {}, g = function (k) { return v[k] || ((j.contacts || []).filter(function (p) { return p[k]; })[0] || {})[k] || ''; }; return { tel: g('phone'), wa: g('wa') }; }).catch(function () { delete got[id]; return null; }); }
  function end(go) { if (!s) return; var x = s; s = null; if (!x.on) return; x.r.style.transform = ''; x.r.classList.remove('vp-sw'); x.h.remove(); setTimeout(function () { x.r.style.transition = ''; }, 200);
    x.r.addEventListener('click', stop, true); setTimeout(function () { x.r.removeEventListener('click', stop, true); }, 350); if (!go || Math.abs(x.d) < 80) return;
    reach(x.r.dataset.id).then(function (c) { delete got[x.r.dataset.id]; if (!c) return K.toast(W.err, 'error'); var u = x.d > 0 ? (c.tel ? 'tel:' + c.tel.replace(/[^\d+]/g, '') : '') : (c.wa ? 'https://wa.me/' + c.wa : ''); if (u) location.href = u; else K.toast(W.noTel, 'info'); }); }
  function stop(e) { e.stopPropagation(); e.preventDefault(); }
  root.addEventListener('touchstart', function (e) { var r = e.target.closest('[data-mk-row]'); end(false); if (!r || e.touches.length > 1 || e.target.closest('input,select')) return; s = { r: r, x: e.touches[0].clientX, y: e.touches[0].clientY, d: 0 }; }, { passive: true });
  root.addEventListener('touchmove', function (e) { if (!s) return; var dx = e.touches[0].clientX - s.x, dy = e.touches[0].clientY - s.y;
    if (!s.on) { if (Math.abs(dy) > 10 || e.touches.length > 1) { s = null; return; } if (Math.abs(dx) < 14) return; s.on = 1; if (getComputedStyle(s.r.parentNode).position === 'static') s.r.parentNode.style.position = 'relative'; s.r.classList.add('vp-sw'); s.h = document.createElement('div'); s.h.className = 'vp-h'; s.h.setAttribute('aria-hidden', 'true'); s.h.style.top = s.r.offsetTop + 'px'; s.h.style.height = s.r.offsetHeight + 'px'; s.h.innerHTML = '<span>' + K.ic('phone', 'w-4 h-4') + esc(W.call) + '</span><span>WhatsApp' + K.ic('chat', 'w-4 h-4') + '</span>'; s.r.parentNode.appendChild(s.h); reach(s.r.dataset.id); }
    e.preventDefault(); s.d = Math.max(-130, Math.min(130, dx)); s.r.style.transform = 'translateX(' + s.d + 'px)'; s.h.className = 'vp-h ' + (dx > 0 ? 'a' : 'b') + (Math.abs(dx) >= 80 ? ' on' : ''); }, { passive: false });
  root.addEventListener('touchend', function () { end(true); }); root.addEventListener('touchcancel', function () { end(false); });
  try { if (matchMedia('(pointer:coarse)').matches && root.querySelector('[data-mk-row]') && !localStorage.getItem('vd-sw')) { localStorage.setItem('vd-sw', '1'); K.toast(W.sw, 'info'); } } catch (e) {}
})();
