/* نافذة الحملة السريعة: إيقاف/تشغيل وتعديل الميزانية من غير ما تسيب القايمة */
(function () {
  var C = window.ADX2, L = window.ADX5; if (!C || !L) return; var S = C.s;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function send(data) { var f = new FormData(); f.append('_csrf', C.csrf); f.append('ajax', '1'); Object.keys(data).forEach(function (k) { [].concat(data[k]).forEach(function (v) { f.append(k, v); }); });
    return fetch(C.aiUrl, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  window.adsDrawerActions = function (dr, d) {
    var amt = function (v) { return window.adsAmt ? window.adsAmt(v) : +v || 0; }; // أرقام عربية وفواصل كما في باقي الصفحة
    var active = d.st === 'active' || d.st === 'pending_review', can = C.canSpend, bar = document.createElement('div');
    bar.className = 'px-5 py-3 border-b border-ink-200 bg-ink-50/60 space-y-3';
    var st = active ? (!can ? '' : '<button type="button" class="btn-ghost !py-1.5 !text-sm" data-a="pause">' + esc(L.pause) + '</button>')
      : (d.st === 'paused' ? (can ? '<button type="button" class="btn-primary !py-1.5 !text-sm" data-a="resume">' + esc(L.resume) + '</button>' : '<span class="text-xs text-ink-500">' + esc(L.ownerOnly) + '</span>') : '');
    var bud = d.b && d.b[2] && can ? '<div class="flex flex-wrap items-center gap-2 text-sm"><span class="text-ink-600">' + esc(L.budget) + '</span><input type="text" inputmode="decimal" autocomplete="off" class="input !mt-0 !py-1 !h-9 !w-28 text-sm" aria-label="' + esc(L.budget) + '" data-bud value="' + esc(d.b[0]) + '" dir="ltr">' +
      '<select class="input !mt-0 !py-0 !h-9 !w-auto text-sm" aria-label="' + esc(L.type) + '" data-bt>' + ['daily', 'lifetime'].filter(function (k) { return !d.b[3] || d.b[3].indexOf(k) >= 0; }).map(function (k) { return '<option value="' + k + '"' + (d.b[1] === k ? ' selected' : '') + '>' + esc(L[k]) + '</option>'; }).join('') + '</select>' +
      '<span class="text-xs text-ink-500" dir="ltr">' + esc(d.cur || '') + '</span><button type="button" class="btn-primary !py-1.5 !text-sm hidden" data-a="budget">' + esc(L.save) + '</button></div>' : '';
    if (!st && !bud) return;
    bar.innerHTML = '<div class="flex flex-wrap items-center gap-2">' + st + '<span class="text-[11px] text-ink-500 ms-auto" data-msg role="status"></span></div>' + bud +
      (can ? '<label class="hidden items-center gap-2 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-2.5 py-1.5" data-conf><input type="checkbox" data-ok> ' + esc(L.confirm) + '</label>' : '');
    var head = dr.firstElementChild; head.after(bar);
    var b = bar.querySelector('[data-bud]'), bt = bar.querySelector('[data-bt]'), save = bar.querySelector('[data-a="budget"]'), conf = bar.querySelector('[data-conf]'), msg = bar.querySelector('[data-msg]');
    function needConf(on) { if (conf) { conf.classList.toggle('hidden', !on); conf.classList.toggle('flex', on); } }
    function changed() { var c = b && (amt(b.value) !== +d.b[0] || bt.value !== d.b[1]); if (save) save.classList.toggle('hidden', !c); msg.textContent = c && bt.value === 'lifetime' && d.b[1] !== 'lifetime' ? L.lifeWarn : ''; msg.className = 'text-[11px] text-amber-700 ms-auto'; needConf(!!c || !!bar.querySelector('[data-a="resume"]:focus')); }
    if (b) { b.addEventListener('input', changed); bt.addEventListener('change', changed); }
    bar.addEventListener('click', function (e) {
      var x = e.target.closest('[data-a]'); if (!x) return; var a = x.dataset.a, ok = conf && conf.querySelector('[data-ok]').checked;
      if ((a === 'resume' || a === 'budget') && !ok) { needConf(true); msg.textContent = L.needConf; msg.className = 'text-[11px] text-amber-700 ms-auto'; return; }
      if (a === 'budget' && !(amt(b.value) > 0)) { msg.textContent = L.badAmt; msg.className = 'text-[11px] text-red-600 ms-auto'; b.focus(); return; }
      x.disabled = true; msg.textContent = L.busy; msg.className = 'text-[11px] text-ink-500 ms-auto';
      var req = a === 'budget' ? { action: 'bulk_budget', 'items[]': [d.id + '|' + d.pf + '|' + amt(b.value) + '|' + bt.value + '|' + d.b[0] + '|' + d.b[1]], confirm_spend: 1 } : { action: 'bulk_status', to: a === 'pause' ? 'paused' : 'active', 'ids[]': [d.id + '|' + d.pf], confirm_spend: ok ? 1 : '' };
      var fire = function () { send(req).then(function (j) {
        if (j.need === 'big') { x.disabled = false; msg.textContent = ''; return fxOk(j.msg, function () { req.confirm_big = 1; x.disabled = true; msg.textContent = L.busy; fire(); }, { danger: true, ok: L.save }); }
        if (!j.ok) { x.disabled = false; msg.textContent = j.msg || L.err; msg.className = 'text-[11px] text-red-600 ms-auto'; return; } msg.textContent = L.done; msg.className = 'text-[11px] text-lime-700 ms-auto'; setTimeout(function () { location.reload(); }, 700); })
        .catch(function () { x.disabled = false; msg.textContent = L.err; msg.className = 'text-[11px] text-red-600 ms-auto'; }); };
      fire();
    });
    var rs = bar.querySelector('[data-a="resume"]'); if (rs) rs.addEventListener('mouseenter', function () { needConf(true); });
  };
})();
