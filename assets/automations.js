/* محرر الرد التلقائي: النوع والحسابات، طريقة الرد، تجربة ومعاينة حية (المشترك في automation-common.js) */
(function () {
  var A = window.AUX; if (!A || !window.AuCommon) return;
  var U = AuCommon(A), $ = U.$, $$ = U.$$, form = $('#au-form'); if (!form) return;
  var local = form.dataset.local === '1', accs = $('#au-accs'), modeH = $('#au-mode'), tryIn = $('#au-try'), F = form.elements, G = null;
  function isDm() { return accs ? !!$('#au-tg input[value=dm]:checked') : A.isDm; }
  function plats() { return accs ? $$('input:checked', accs).map(function (i) { return i.dataset.plat; }) : [A.plat]; }
  function anyDm() { return isDm() || plats().some(function (p) { return A.dm.indexOf(p) > -1; }); }
  function allDm() { var p = plats(); return isDm() || (p.length > 0 && p.every(function (x) { return A.dm.indexOf(x) > -1; })); }
  function ai(field) { return !!form.querySelector('[name=' + field + '][value=ai]:checked'); }
  var chips = U.chips({ onChange: function () { sync(); }, hint: function (n) { var d = isDm(); return n ? (d ? A.kwNd : A.kwN).replace('%s', n) : (d ? A.kwAnyD : A.kwAny); }, sugg: function () { return isDm() ? A.suggD : A.sugg; } });

  function targetUi() {
    var d = isDm();
    $$('[data-cm][data-dm]').forEach(function (e) { e.textContent = d ? e.dataset.dm : e.dataset.cm; });
    $$('[data-cmonly]').forEach(function (e) { e.classList.toggle('hidden', d); }); $$('[data-dmonly]').forEach(function (e) { e.classList.toggle('hidden', !d); });
    if (accs) {
      var labels = $$('label', accs), hid = 0;
      labels.forEach(function (l) { var i = $('input', l), ok = i.dataset[d ? 'd' : 'c'] === '1'; l.classList.toggle('hidden', !ok); if (!ok) { i.checked = false; hid++; } });
      if (!$('input:checked', accs)) { var f = $('label:not(.hidden) input', accs); if (f) f.checked = true; }
      var h = $('#au-acchint'); h.classList.toggle('hidden', !hid); h.textContent = (d ? h.dataset.d : h.dataset.c).replace('%s', hid);
    }
    platUi();
  }
  function platUi() {
    var dm = anyDm(), req = !isDm() && !allDm();
    $('#au-dmwrap').classList.toggle('hidden', !dm); $('#au-nodm').classList.toggle('hidden', dm || !plats().length);
    var rl = $('#au-reqlbl'); if (rl) rl.textContent = req ? A.required : A.optional;
    if (F.comment_reply) F.comment_reply.placeholder = dm ? A.phR : A.phNoDm;
    if (tryIn) tryIn.placeholder = isDm() ? A.tryPhD : A.tryPhC;
  }
  function picks() {
    $$('[data-mode]', $('#au-modes')).forEach(function (b) { var on = b.dataset.mode === modeH.value; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
    $$('label.au-kc', form).forEach(function (l) { l.classList.toggle('on', $('input', l).checked); });
    $$('[data-for-mode]').forEach(function (e) { var p = e.dataset.forMode.split(':'); e.classList.toggle('hidden', ai(p[0]) !== (p[1] === 'ai')); });
  }
  function preview() {
    var v = tryIn.value.trim(), d = isDm(), kws = chips.list(), r = v ? U.match(kws, modeH.value, v) : undefined, go = !v || !!r;
    U.result($('#au-res'), r, d ? A.anyD : A.anyC);
    $('#pv-c').textContent = v || kws[0] || A.sampleC;
    var rp = F.comment_reply ? F.comment_reply.value.trim() : '', dm = F.dm_message.value.trim(), ar = ai('reply_mode'), ad = ai('dm_mode');
    $('#pv-rw').classList.toggle('hidden', d || !go); $('#pv-dw').classList.toggle('hidden', !anyDm() || !go); $('#pv-none').classList.toggle('hidden', go);
    $('#pv-r').textContent = ar ? A.aiPv : (rp || A.emptyR); $('#pv-r').classList.toggle('opacity-60', !ar && !rp);
    $('#pv-d').textContent = ad ? A.aiPv : (dm || A.emptyD); $('#pv-d').classList.toggle('opacity-60', !ad && !dm);
  }
  function onLbl() { var l = $('.au-onlbl'); l.textContent = F.is_active.checked ? A.on : A.off; }
  function sync() { picks(); platUi(); preview(); U.counter(form); onLbl(); if (G) G.dirty(); }

  $$('[data-mode]', $('#au-modes')).forEach(function (b) { b.onclick = function () { modeH.value = b.dataset.mode; sync(); }; });
  form.addEventListener('input', sync); form.addEventListener('change', function (e) { if (e.target.name === 'targets[]') { targetUi(); chips.draw(); } sync(); });
  tryIn.addEventListener('input', preview);
  form.addEventListener('submit', function (e) {
    chips.flush();
    var err = '', el = null, d = isDm(), rp = ai('reply_mode') || !!(F.comment_reply && F.comment_reply.value.trim()), dm = ai('dm_mode') || !!F.dm_message.value.trim(), post = F.platform_post_id && F.platform_post_id.value.trim();
    if (!F.name.value.trim()) { err = A.needName; el = F.name; }
    else if (!plats().length) err = A.needAcc;
    else if (d) { if (!dm) { err = A.needDm; el = F.dm_message; } }
    else if (post && plats().length > 1) { err = A.onePost; el = F.platform_post_id; }
    else if (!local && anyDm() && !dm) { err = A.needDm; el = F.dm_message; }
    else if (!rp && !allDm()) { err = A.needReply; el = F.comment_reply; }
    else if (!rp && !dm) { err = A.needAny; el = F.comment_reply; }
    $('#au-err').textContent = err; if (!err) return;
    e.preventDefault(); e.stopImmediatePropagation(); if (el) { var dt = el.closest('details'); if (dt) dt.open = true; el.focus(); }
  });
  // تشغيل/إيقاف من القائمة لا يُعد تعديلًا في المحرر
  document.addEventListener('au:status', function (e) { if (e.detail.id !== A.id) return; var was = G.dirty(); F.is_active.checked = e.detail.on; onLbl(); if (!was) G.reset(); else G.dirty(); });

  chips.draw(); targetUi(); G = U.guard(form, $('#au-dirty')); sync(); G.reset();
  if (!F.name.value && !('ontouchstart' in window)) F.name.focus();
})();
