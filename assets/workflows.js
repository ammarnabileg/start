/* المحادثات التلقائية: زر التشغيل، ونموذج الإنشاء بتجربة ومعاينة حية (المشترك في automation-common.js) */
(function () {
  var W = window.WFX; if (!W || !window.AuCommon) return;
  var U = AuCommon(W), $ = U.$, $$ = U.$$;
  var rb = $('#wf-run');
  if (rb) {
    rb.addEventListener('click', function () { rb.disabled = true; U.setStatus(rb.dataset.id, 'index.php?p=workflows', rb.dataset.st !== 'active').then(function () { rb.disabled = false; }); });
    document.addEventListener('au:status', function (e) { if (e.detail.id !== rb.dataset.id) return; var on = e.detail.status === 'active'; rb.dataset.st = e.detail.status; rb.textContent = on ? W.stop : W.run; rb.className = on ? 'btn-ghost' : 'btn-primary'; $('#wf-stbadge').innerHTML = W.st[e.detail.status]; });
  }
  var form = $('#wf-form'); if (!form) return;
  var F = form.elements, mt = $('#wf-mt'), txt = F.text, tryIn = $('#wf-try'), G = null;
  var chips = U.chips({ onChange: function () { sync(); }, hint: function (n) { return n ? W.kwN.replace('%s', n) : W.kwAny; }, sugg: function () { return W.sugg; } });
  function badVars() { var out = [], m, re = /\{\{\s*([^{}]*?)\s*\}\}/g; while ((m = re.exec(txt.value))) if (m[1] !== 'contact.name' && out.indexOf(m[0]) < 0) out.push(m[0]); return out; }
  function sync() {
    var kws = chips.list(), v = tryIn.value.trim(), r = v ? U.match(kws, mt.value, v) : undefined, go = !v || !!r, bad = badVars(), bv = $('#wf-badvar'), out = $('#pv-out'), m = txt.value.trim();
    $$('[data-m]', $('#wf-mts')).forEach(function (b) { var on = b.dataset.m === mt.value; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); b.disabled = !kws.length; });
    $('#wf-mts').classList.toggle('opacity-50', !kws.length);
    U.result($('#wf-res'), r, W.any);
    $('#pv-in').textContent = v || kws[0] || W.sampleIn;
    out.textContent = m.replace(/\{\{\s*contact\.name\s*\}\}/g, function () { return W.sampleName; }) || W.emptyOut; out.classList.toggle('opacity-60', !m);
    $('#pv-ow').classList.toggle('hidden', !go); $('#pv-none').classList.toggle('hidden', go);
    bv.classList.toggle('hidden', !bad.length); bv.textContent = bad.length ? W.badVar.replace('%s', bad.join(' ')) : '';
    U.counter(form); if (G) G.dirty();
  }
  $$('[data-m]').forEach(function (b) { b.onclick = function () { mt.value = b.dataset.m; sync(); }; });
  // يُدرج عند المؤشر، ولو كان في أول النص
  $$('[data-var]').forEach(function (b) { b.onclick = function () { txt.setRangeText(b.dataset.var, txt.selectionStart, txt.selectionEnd, 'end'); txt.focus(); sync(); }; });
  form.addEventListener('input', sync); form.addEventListener('change', sync); tryIn.addEventListener('input', sync);
  form.addEventListener('submit', function (e) {
    chips.flush(); var err = '', el = null;
    if (!$('#wf-accs input:checked')) err = W.needAcc;
    else if (!F.name.value.trim() || !txt.value.trim()) { err = W.needName; el = F.name.value.trim() ? txt : F.name; }
    else if (badVars().length) { err = W.badVar.replace('%s', badVars().join(' ')); el = txt; }
    $('#au-err').textContent = err; if (err) { e.preventDefault(); e.stopImmediatePropagation(); if (el) el.focus(); return; }
    if (e.submitter && e.submitter.name === 'run' && !form.dataset.ovOk) { e.preventDefault(); e.stopImmediatePropagation(); U.overlap(form, 'index.php?p=workflows', e.submitter); return; }
    delete form.dataset.ovOk;
  });
  U.mobilePreview(form); chips.draw(); G = U.guard(form, $('#au-dirty')); sync(); G.reset(); if (!('ontouchstart' in window)) F.name.focus();
})();
