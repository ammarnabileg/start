/* طلب نقل العميل والقرار فيه: من نافذة العميل ومن صف القائمة */
(function () {
  var P = window.PDM, LP = window.LeadPopup, C = window.LP; if (!P || !LP || !C) return;
  var T = P.T, bar = document.getElementById('pd-mv'), ask = document.getElementById('pd-ask'), dl = document.getElementById('pr-dlg'), lead = 0, st = null;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
  function f(s, a, b) { return s.replace('%1$s', a).replace('%2$s', b).replace('%s', a); }
  function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
  function api(id, d) { var b = new FormData(); b.append('_csrf', C.csrf); b.append('id', id); Object.keys(d).forEach(function (k) { b.append(k, d[k]); });
    return fetch(C.importUrl, { method: 'POST', body: b, credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (t) { var j = JSON.parse(t.slice(t.indexOf('{'))); if (!j.ok) throw new Error(j.error || T.err); return j; }); }
  function fail(e) { toast(e && !(e instanceof SyntaxError || e instanceof TypeError) && e.message || T.err, 'error'); }
  function opts(skip) { return Object.keys(P.members).filter(function (k) { return +k !== +skip; }).map(function (k) { return '<option value="' + k + '">' + esc(P.members[k]) + '</option>'; }).join(''); }
  function rowOf(id) { return document.querySelector('[data-mk-row][data-id="' + id + '"]'); }
  /* بعد أي تغيير: النافذة، والصف، وحرف المسؤول */
  function done(id, j, msg) {
    toast(msg); var r = rowOf(id), c = LP.cur(), s = r && r.querySelector('.mv-row'); if (s && !(j.mv && j.mv.req)) s.remove();
    var x = c && +LP.jd(c).id === id ? c : r; if (x) { LP.upd(x, 'owner', j.owner); if (LP.H().onOwner && x.isConnected) LP.H().onOwner(x, j.owner); var o = document.getElementById('pd-owner'); if (o && x === c) o.value = String(j.owner); }
    if (lead === id) { paint(j.mv); LP.reload(); }
  }
  function paint(m) {
    st = m || null; if (ask) ask.hidden = !(m && m.ask && !m.req); if (!bar) return; var h = '';
    if (m && m.req) { var q = m.req;
      h = '<div><b>' + esc(q.mine ? f(T.wait, q.to) : f(T.req, q.from, q.to)) + '</b><small>' + esc(q.at) + '</small><p dir="auto">' + esc(q.why) + '</p></div><div class="mv-act">' +
        (q.dec ? '<select data-mv-to aria-label="' + esc(T.oth) + '">' + opts(LP.cur() ? LP.jd(LP.cur()).owner : 0) + '</select><button type="button" class="btn-primary !py-1.5 !text-xs" data-mv-ok>' + esc(T.yes) + '</button><button type="button" class="btn-ghost !py-1.5 !text-xs" data-mv-rej>' + esc(T.no) + '</button>' : '<button type="button" class="btn-ghost !py-1.5 !text-xs" data-mv-un>' + esc(T.un) + '</button>') + '</div>';
    } else if (m && m.ro) h = '<div><b>' + esc(m.own ? f(T.ro, m.own) : T.ro0) + '</b></div>';
    bar.innerHTML = h; bar.hidden = !h; var s = bar.querySelector('[data-mv-to]'); if (s && st.req) s.value = String(st.req.toId);
  }
  function dlg(title, body, go, cb) {
    var d = document.createElement('dialog'); d.className = 'mk-dlg mv-dlg'; d.setAttribute('aria-label', title);
    d.innerHTML = '<form data-no-ajax><h3>' + esc(title) + '</h3>' + body + '<div class="mv-foot"><button type="button" class="btn-ghost" data-x>' + esc(T.x) + '</button><button class="btn-primary">' + esc(go) + '</button></div></form>';
    document.body.appendChild(d); d.addEventListener('close', function () { d.remove(); }); d.querySelector('[data-x]').addEventListener('click', function () { d.close(); });
    d.querySelector('form').addEventListener('submit', function (e) { e.preventDefault(); var b = this.querySelector('.btn-primary'); b.disabled = true; cb(this.elements).then(function () { d.close(); }).catch(function (x) { b.disabled = false; fail(x); }); }); d.showModal();
  }
  function reject(id, rid) { dlg(T.noH, '<label>' + esc(T.noP) + '<textarea name="note" rows="3" maxlength="500" class="input" dir="auto"></textarea></label>', T.no, function (el) { return api(id, { action: 'move_decide', rid: rid, yes: 0, note: el.note.value }).then(function (j) { done(id, j, T.noD); }); }); }
  if (ask) ask.addEventListener('click', function () { var id = lead; dlg(T.h, '<label>' + esc(T.to) + '<select name="to" class="input" required><option value="">' + esc(T.pick) + '</option>' + opts(P.me) + '</select></label><label>' + esc(T.why) + '<textarea name="why" rows="3" minlength="3" maxlength="500" required class="input" dir="auto" placeholder="' + esc(T.whyP) + '"></textarea></label><p>' + esc(T.keep) + '</p>', T.send,
    function (el) { return api(id, { action: 'move_ask', to: el.to.value, why: el.why.value }).then(function (j) { done(id, j, T.sent); }); }); });
  if (bar) bar.addEventListener('click', function (e) { var b = e.target.closest('button'), id = lead; if (!b || !st || !st.req) return; var rid = st.req.id;
    if (b.hasAttribute('data-mv-rej')) return reject(id, rid); b.disabled = true;
    (b.hasAttribute('data-mv-un') ? api(id, { action: 'move_cancel' }).then(function (j) { done(id, j, T.unD); }) : api(id, { action: 'move_decide', rid: rid, yes: 1, to: bar.querySelector('[data-mv-to]').value }).then(function (j) { done(id, j, T.okD); })).catch(function (x) { b.disabled = false; fail(x); }); });
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-mv-yes],[data-mv-no]'); if (!b) return; e.preventDefault(); e.stopPropagation(); var id = +b.closest('[data-mk-row]').dataset.id;
    if (b.dataset.mvNo) return reject(id, b.dataset.mvNo); b.disabled = true; api(id, { action: 'move_decide', rid: b.dataset.mvYes, yes: 1 }).then(function (j) { done(id, j, T.okD); }).catch(function (x) { b.disabled = false; fail(x); }); }, true);
  LP.onOpen(function (d) { if (lead !== +d.id) paint(null); lead = +d.id; });
  LP.onData(function (j, d) { lead = +d.id; paint(j.mv); if (dl) dl.classList.toggle('mv-ro', !!(j.mv && j.mv.ro)); });
})();
