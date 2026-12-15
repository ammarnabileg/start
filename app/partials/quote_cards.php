<?php
// بطاقات نصية: ملف نصوص → صور بخط المستخدم → صفوف في الجدولة بالجملة. الرسم في المتصفح (تشكيل العربي صحيح).
$qcFonts = ['Aref Ruqaa' => 'Aref+Ruqaa:wght@400;700', 'Amiri' => 'Amiri:wght@400;700', 'Noto Naskh Arabic' => 'Noto+Naskh+Arabic:wght@400;700', 'Reem Kufi' => 'Reem+Kufi:wght@400;700', 'El Messiri' => 'El+Messiri:wght@400;700', 'Cairo' => 'Cairo:wght@400;700', 'Tajawal' => 'Tajawal:wght@400;700', 'Lateef' => 'Lateef:wght@400;700'];
?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?<?= e(implode('&', array_map(fn($f) => 'family=' . $f, $qcFonts))) ?>&display=swap">
<style>
#bk-qc .qc-pv{display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:.5rem;max-height:40vh;overflow:auto}
#bk-qc .qc-pv canvas{width:100%;height:auto;border:1px solid rgba(148,163,184,.4);border-radius:.5rem;background:#fff}
#bk-qc .qc-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:.6rem}
</style>
<div id="bk-qc" class="fixed inset-0 z-[60] hidden grid place-items-center p-4" aria-hidden="true">
  <div class="absolute inset-0 bg-black/50" data-qcx></div>
  <div class="relative card p-5 w-full max-w-3xl space-y-3 max-h-[92vh] overflow-auto" role="dialog" aria-modal="true" aria-labelledby="bk-qc-h">
    <div class="flex items-center gap-2"><h3 id="bk-qc-h" class="font-bold text-ink-900"><?= e(t('بطاقات نصية')) ?></h3><button type="button" class="ms-auto btn-ghost !py-1" data-qcx>✕</button></div>
    <p class="text-xs text-ink-500"><?= e(t('ملف نصي (.txt): افصل بين كل بطاقة وأخرى بسطر فارغ. إن لم توجد أسطر فارغة فكل سطر بطاقة.')) ?></p>
    <div class="qc-row">
      <label class="block"><span class="label"><?= e(t('ملف النصوص')) ?></span><input type="file" id="qc-file" accept=".txt,text/plain" class="input"></label>
      <label class="block"><span class="label"><?= e(t('الخط')) ?></span><select id="qc-font" class="input"><?php foreach ($qcFonts as $n => $_): ?><option><?= e($n) ?></option><?php endforeach; ?><option value="__own"><?= e(t('خطي (ارفع ملف الخط)')) ?></option></select></label>
      <label class="block hidden" id="qc-own"><span class="label"><?= e(t('ملف الخط (TTF / OTF / WOFF)')) ?></span><input type="file" id="qc-fontf" accept=".ttf,.otf,.woff,.woff2" class="input"></label>
      <label class="block"><span class="label"><?= e(t('المقاس')) ?></span><select id="qc-size" class="input"><option value="1080x1350">1080×1350 (4:5)</option><option value="1080x1080">1080×1080</option><option value="1080x1920">1080×1920 (Story)</option></select></label>
    </div>
    <div class="qc-row">
      <label class="block"><span class="label"><?= e(t('لون الخلفية')) ?></span><input type="color" id="qc-bg" value="#ffffff" class="input !p-1 h-10"></label>
      <label class="block"><span class="label"><?= e(t('لون النص')) ?></span><input type="color" id="qc-fg" value="#111111" class="input !p-1 h-10"></label>
      <label class="block"><span class="label"><?= e(t('حجم الخط')) ?></span><input type="range" id="qc-fs" min="36" max="110" value="62" class="w-full"></label>
      <label class="block"><span class="label"><?= e(t('التوقيع أسفل الصورة')) ?></span><input id="qc-sig" class="input" dir="ltr" placeholder="@yourbrand" maxlength="60"></label>
    </div>
    <div class="qc-row">
      <label class="block"><span class="label"><?= e(t('رسمة فوق النص (اختياري)')) ?></span><input type="file" id="qc-art" accept="image/*" class="input"></label>
      <label class="flex items-center gap-2 text-sm mt-6"><input type="checkbox" id="qc-cap"> <?= e(t('استخدم النص نفسه كنص للمنشور')) ?></label>
    </div>
    <div id="qc-msg" class="text-sm text-ink-600" role="status"></div>
    <div class="qc-pv" id="qc-pv"></div>
    <div class="flex gap-2"><button type="button" id="qc-go" class="btn-primary" disabled><?= e(t('ارفع الصور وأضفها للجدول')) ?></button><button type="button" class="btn-ghost" data-qcx><?= e(t('إلغاء')) ?></button></div>
  </div>
</div>
<script>
(function () {
  var Q = <?= json_encode(['csrf' => csrf_token(), 'post' => url('media'), 's' => [
      'n' => t('%s بطاقة'), 'up' => t('جارٍ رفع %s من %s…'), 'fail' => t('تعذر رفع بعض الصور: %s'), 'none' => t('لم نجد نصوصًا في الملف.'), 'max' => t('الحد الأقصى 100 بطاقة؛ أخذنا أول 100.'), 'font' => t('تعذر تحميل ملف الخط.'),
  ]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var rt = 0, $ = function (s) { return document.querySelector(s); }, box = $('#bk-qc'), texts = [], art = null, fam = 'Aref Ruqaa', K = 'qc_prefs_<?= (int)ws('id') ?>';
  function f(s) { var a = [].slice.call(arguments, 1), i = 0; return s.replace(/%s/g, function () { return a[i++]; }); }
  function open() { box.classList.remove('hidden'); box.setAttribute('aria-hidden', 'false'); }
  function close() { box.classList.add('hidden'); box.setAttribute('aria-hidden', 'true'); }
  $('#bk-qc-btn').onclick = open;
  box.querySelectorAll('[data-qcx]').forEach(function (x) { x.onclick = close; });
  try { var pr = JSON.parse(localStorage.getItem(K) || '{}'); ['font', 'size', 'bg', 'fg', 'fs', 'sig'].forEach(function (k) { if (pr[k] != null && k !== 'font') $('#qc-' + k).value = pr[k]; }); if (pr.font && pr.font !== '__own') { $('#qc-font').value = pr.font; fam = pr.font; } } catch (e) {}
  function save() { try { localStorage.setItem(K, JSON.stringify({ font: $('#qc-font').value, size: $('#qc-size').value, bg: $('#qc-bg').value, fg: $('#qc-fg').value, fs: $('#qc-fs').value, sig: $('#qc-sig').value })); } catch (e) {} }
  function parse(t) {
    t = t.replace(/\r/g, '').trim(); if (!t) return [];
    var parts = /\n\s*\n/.test(t) ? t.split(/\n\s*\n+/) : t.split('\n');
    return parts.map(function (x) { return x.trim(); }).filter(Boolean);
  }
  function wrap(ctx, text, maxW) {
    var out = [];
    text.split('\n').forEach(function (para) {
      var words = para.split(/\s+/), line = '';
      words.forEach(function (w) { var test = line ? line + ' ' + w : w; if (ctx.measureText(test).width > maxW && line) { out.push(line); line = w; } else line = test; });
      out.push(line);
    });
    return out;
  }
  function draw(cv, text) {
    var sz = $('#qc-size').value.split('x'), W = +sz[0], H = +sz[1], ctx = cv.getContext('2d'), fs = +$('#qc-fs').value, pad = W * 0.1;
    cv.width = W; cv.height = H;
    ctx.fillStyle = $('#qc-bg').value; ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = $('#qc-fg').value; ctx.direction = 'rtl'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.font = fs + 'px "' + fam + '"';
    var lines = wrap(ctx, text, W - pad * 2), lh = fs * 1.75;
    while (lines.length * lh > H * 0.6 && fs > 28) { fs -= 4; ctx.font = fs + 'px "' + fam + '"'; lh = fs * 1.75; lines = wrap(ctx, text, W - pad * 2); }
    var artH = 0;
    if (art) { artH = Math.min(H * 0.28, art.height * (W * 0.4 / art.width)); var aw = art.width * (artH / art.height); }
    var blockH = lines.length * lh + (art ? artH + lh : 0), y = (H - blockH) / 2;
    if (art) { ctx.drawImage(art, (W - aw) / 2, y, aw, artH); y += artH + lh; }
    lines.forEach(function (l, i) { ctx.fillText(l, W / 2, y + lh * i + lh / 2); });
    var sig = $('#qc-sig').value.trim();
    if (sig) { ctx.font = '600 ' + Math.round(W * 0.022) + 'px Alexandria, sans-serif'; ctx.direction = 'ltr'; ctx.globalAlpha = .75; ctx.fillText(sig, W / 2, H - H * 0.06); ctx.globalAlpha = 1; }
  }
  function render() {
    save();
    var pv = $('#qc-pv'), tk = ++rt; pv.innerHTML = '';
    if (!texts.length) { $('#qc-go').disabled = true; return; }
    document.fonts.load('62px "' + fam + '"', 'ضع').catch(function () {}).then(function () {
      if (tk !== rt) return; pv.innerHTML = '';
      texts.forEach(function (t) { var cv = document.createElement('canvas'); draw(cv, t); pv.appendChild(cv); });
      $('#qc-go').disabled = false;
    });
  }
  $('#qc-file').onchange = function () {
    var fl = this.files[0]; if (!fl) return;
    fl.text().then(function (t) {
      texts = parse(t); var m = '';
      if (texts.length > 100) { texts = texts.slice(0, 100); m = ' ' + Q.s.max; }
      $('#qc-msg').textContent = texts.length ? f(Q.s.n, texts.length) + m : Q.s.none; render();
    });
  };
  $('#qc-font').onchange = function () {
    var own = this.value === '__own'; $('#qc-own').classList.toggle('hidden', !own);
    if (!own) { fam = this.value; render(); }
  };
  $('#qc-fontf').onchange = function () {
    var fl = this.files[0]; if (!fl) return;
    fl.arrayBuffer().then(function (buf) { var ff = new FontFace('QCUser', buf); return ff.load(); }).then(function (ff) { document.fonts.add(ff); fam = 'QCUser'; render(); })
      .catch(function () { $('#qc-msg').textContent = Q.s.font; });
  };
  $('#qc-art').onchange = function () {
    var fl = this.files[0]; if (!fl) { art = null; render(); return; }
    var im = new Image(); im.onload = function () { art = im; render(); }; im.src = URL.createObjectURL(fl);
  };
  ['#qc-size', '#qc-bg', '#qc-fg', '#qc-fs', '#qc-sig'].forEach(function (s) { $(s).addEventListener(s === '#qc-sig' || s === '#qc-fs' ? 'input' : 'change', render); });
  $('#qc-go').onclick = function () {
    var btn = this, cvs = [].slice.call(document.querySelectorAll('#qc-pv canvas')), out = [], errs = [], i = 0;
    btn.disabled = true;
    (function next() {
      if (i >= cvs.length) {
        btn.disabled = false;
        if (errs.length) $('#qc-msg').textContent = f(Q.s.fail, errs.join(' · '));
        if (out.length) { window.bkAddCards(out, $('#qc-cap').checked); close(); }
        return;
      }
      var part = cvs.slice(i, i + 5), base = i; i += 5;
      $('#qc-msg').textContent = f(Q.s.up, Math.min(i, cvs.length), cvs.length);
      Promise.all(part.map(function (cv) { return new Promise(function (r) { cv.toBlob(r, 'image/png'); }); })).then(function (blobs) {
        var fd = new FormData(); fd.append('_csrf', Q.csrf); fd.append('action', 'upload'); fd.append('folder', '');
        blobs.forEach(function (b, k) { fd.append('files[]', b, 'card-' + (base + k + 1) + '.png'); });
        return fetch(Q.post, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
      }).then(function (j) {
        (j.items || []).forEach(function (it, k) { var m = /card-(\d+)/.exec(it.name || ''), ix = m ? +m[1] - 1 : base + k; out.push({ id: it.id, name: it.name, text: texts[ix] || '' }); });
        if (j.errors && j.errors.length) errs = errs.concat(j.errors);
        next();
      }).catch(function (e) { errs.push(String(e && e.message || e)); next(); });
    })();
  };
})();
</script>
