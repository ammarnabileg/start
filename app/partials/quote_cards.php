<?php
// بطاقات نصية: ملف نصوص → صور بخط المستخدم → صفوف في الجدولة بالجملة. الرسم في المتصفح (تشكيل العربي صحيح).
$qcFonts = ['Aref Ruqaa' => 'Aref+Ruqaa:wght@400;700', 'Amiri' => 'Amiri:wght@400;700', 'Noto Naskh Arabic' => 'Noto+Naskh+Arabic:wght@400;700', 'Reem Kufi' => 'Reem+Kufi:wght@400;700', 'El Messiri' => 'El+Messiri:wght@400;700', 'Cairo' => 'Cairo:wght@400;700', 'Tajawal' => 'Tajawal:wght@400;700', 'Lateef' => 'Lateef:wght@400;700'];
?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?<?= e(implode('&', array_map(fn($f) => 'family=' . $f, $qcFonts))) ?>&display=swap">
<style>
#bk-qc .qc-dlg{display:flex;flex-direction:column;width:100%;max-width:1040px;max-height:92vh;padding:0;overflow:hidden}
#bk-qc .qc-hd,#bk-qc .qc-ft{display:flex;align-items:center;gap:.6rem;padding:.9rem 1.25rem;border-color:rgba(148,163,184,.3)}
#bk-qc .qc-hd{border-bottom-width:1px}#bk-qc .qc-ft{border-top-width:1px}
#bk-qc .qc-body{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.05fr);gap:1.25rem;padding:1.1rem 1.25rem;overflow:auto;flex:1}
@media (max-width:860px){#bk-qc .qc-body{grid-template-columns:1fr}}
#bk-qc .qc-sec{border:1px solid rgba(148,163,184,.3);border-radius:.9rem;padding:.85rem;display:grid;gap:.7rem}
#bk-qc .qc-sec+.qc-sec{margin-top:.75rem}
#bk-qc .qc-st{display:flex;align-items:center;gap:.45rem;font-weight:700;font-size:.85rem}
#bk-qc .qc-st b{display:grid;place-items:center;width:1.4rem;height:1.4rem;border-radius:999px;background:linear-gradient(135deg,#0891b2,#2563eb);color:#fff;font-size:.72rem}
#bk-qc .qc-g2{display:grid;grid-template-columns:1fr 1fr;gap:.6rem}
#bk-qc .qc-hint{font-size:.72rem;opacity:.65;line-height:1.6}
#bk-qc .qc-sw{display:flex;align-items:center;gap:.5rem}
#bk-qc .qc-sw input[type=color]{width:2.4rem;height:2.4rem;padding:.15rem;border-radius:.6rem;border:1px solid rgba(148,163,184,.45);background:transparent;cursor:pointer}
#bk-qc .qc-x{font-size:.72rem;opacity:.7;text-decoration:underline;cursor:pointer;background:none;border:0;color:inherit}
#bk-qc .qc-side{position:sticky;top:0;align-self:start;display:grid;gap:.6rem}
#bk-qc .qc-stage{display:grid;place-items:center;background:repeating-conic-gradient(rgba(148,163,184,.14) 0 25%,transparent 0 50%) 0 0/18px 18px;border-radius:1rem;padding:.9rem;min-height:300px}
#bk-qc .qc-stage canvas{max-width:100%;max-height:58vh;width:auto;height:auto;border-radius:.4rem;box-shadow:0 10px 30px -10px rgba(0,0,0,.35)}
#bk-qc .qc-nav{display:flex;align-items:center;justify-content:center;gap:.6rem;font-size:.85rem}
#bk-qc .qc-nav button{width:2rem;height:2rem;border-radius:.6rem;border:1px solid rgba(148,163,184,.45)}
#bk-qc .qc-empty{opacity:.6;font-size:.85rem;text-align:center;padding:2rem 1rem}
</style>
<div id="bk-qc" class="fixed inset-0 z-[60] hidden grid place-items-center p-3" aria-hidden="true">
  <div class="absolute inset-0 bg-black/50" data-qcx></div>
  <div class="relative card qc-dlg" role="dialog" aria-modal="true" aria-labelledby="bk-qc-h">
    <div class="qc-hd"><h3 id="bk-qc-h" class="font-bold text-ink-900"><?= e(t('بطاقات نصية')) ?></h3><span id="qc-msg" class="text-sm text-ink-500" role="status"></span><button type="button" class="ms-auto btn-ghost !py-1" data-qcx aria-label="<?= e(t('إغلاق')) ?>">✕</button></div>
    <div class="qc-body">
      <div>
        <section class="qc-sec">
          <div class="qc-st"><b>1</b><?= e(t('النصوص')) ?></div>
          <input type="file" id="qc-file" accept=".txt,text/plain" class="input">
          <p class="qc-hint"><?= e(t('ملف نصي (.txt): افصل بين كل بطاقة وأخرى بسطر فارغ. إن لم توجد أسطر فارغة فكل سطر بطاقة.')) ?></p>
          <label class="flex items-center gap-2 text-sm"><input type="checkbox" id="qc-cap"> <?= e(t('استخدم النص نفسه كنص للمنشور')) ?></label>
        </section>
        <section class="qc-sec">
          <div class="qc-st"><b>2</b><?= e(t('الخلفية')) ?></div>
          <div class="qc-g2">
            <div><span class="label"><?= e(t('اللون')) ?></span><div class="qc-sw"><input type="color" id="qc-bg" value="#ffffff"><span class="qc-hint" id="qc-bgv">#ffffff</span></div></div>
            <label class="block"><span class="label"><?= e(t('المقاس')) ?></span><select id="qc-size" class="input"><option value="1080x1350">1080×1350 (4:5)</option><option value="1080x1080">1080×1080</option><option value="1080x1920">1080×1920 (Story)</option></select></label>
          </div>
          <div><span class="label"><?= e(t('صورة الخلفية (اختياري)')) ?></span><input type="file" id="qc-bgimg" accept="image/*" class="input"><button type="button" class="qc-x hidden" id="qc-bgimg-x"><?= e(t('إزالة الصورة')) ?></button></div>
          <label class="block" id="qc-dimw"><span class="label"><?= e(t('تعتيم الصورة لوضوح النص')) ?></span><input type="range" id="qc-dim" min="0" max="80" value="30" class="w-full"></label>
        </section>
        <section class="qc-sec">
          <div class="qc-st"><b>3</b><?= e(t('النص')) ?></div>
          <div class="qc-g2">
            <label class="block"><span class="label"><?= e(t('الخط')) ?></span><select id="qc-font" class="input"><?php foreach ($qcFonts as $n => $_): ?><option><?= e($n) ?></option><?php endforeach; ?><option value="__own"><?= e(t('خطي (ارفع ملف الخط)')) ?></option></select></label>
            <div><span class="label"><?= e(t('لون النص')) ?></span><div class="qc-sw"><input type="color" id="qc-fg" value="#111111"><span class="qc-hint" id="qc-fgv">#111111</span></div></div>
          </div>
          <label class="block hidden" id="qc-own"><span class="label"><?= e(t('ملف الخط (TTF / OTF / WOFF)')) ?></span><input type="file" id="qc-fontf" accept=".ttf,.otf,.woff,.woff2" class="input"></label>
          <label class="block"><span class="label"><?= e(t('حجم الخط')) ?></span><input type="range" id="qc-fs" min="36" max="110" value="62" class="w-full"></label>
        </section>
        <section class="qc-sec">
          <div class="qc-st"><b>4</b><?= e(t('الهوية')) ?></div>
          <div><span class="label"><?= e(t('شعار أو رسمة (اختياري)')) ?></span><input type="file" id="qc-art" accept="image/*" class="input"><button type="button" class="qc-x hidden" id="qc-art-x"><?= e(t('إزالة الصورة')) ?></button></div>
          <div class="qc-g2" id="qc-artw">
            <label class="block"><span class="label"><?= e(t('المكان')) ?></span><select id="qc-apos" class="input"><option value="above"><?= e(t('فوق النص')) ?></option><option value="top"><?= e(t('أعلى الصورة')) ?></option><option value="bottom"><?= e(t('أسفل الصورة')) ?></option></select></label>
            <label class="block"><span class="label"><?= e(t('الحجم')) ?></span><input type="range" id="qc-asz" min="8" max="60" value="22" class="w-full"></label>
          </div>
          <label class="block"><span class="label"><?= e(t('التوقيع أسفل الصورة')) ?></span><input id="qc-sig" class="input" dir="ltr" placeholder="@yourbrand" maxlength="60"></label>
        </section>
      </div>
      <div class="qc-side">
        <div class="qc-stage" id="qc-stage"><div class="qc-empty" id="qc-empty"><?= e(t('ارفع ملف النصوص لتظهر المعاينة هنا.')) ?></div><canvas id="qc-cv" class="hidden"></canvas></div>
        <div class="qc-nav"><button type="button" id="qc-prev" aria-label="<?= e(t('السابق')) ?>">‹</button><span id="qc-pos">0 / 0</span><button type="button" id="qc-next" aria-label="<?= e(t('التالي')) ?>">›</button></div>
      </div>
    </div>
    <div class="qc-ft"><button type="button" id="qc-go" class="btn-primary" disabled><?= e(t('ارفع الصور وأضفها للجدول')) ?></button><button type="button" class="btn-ghost" data-qcx><?= e(t('إلغاء')) ?></button></div>
  </div>
</div>
<script>
(function () {
  var Q = <?= json_encode(['csrf' => csrf_token(), 'post' => url('media'), 's' => [
      'n' => t('%s بطاقة'), 'up' => t('جارٍ رفع %s من %s…'), 'fail' => t('تعذر رفع بعض الصور: %s'), 'none' => t('لم نجد نصوصًا في الملف.'), 'max' => t('الحد الأقصى 100 بطاقة؛ أخذنا أول 100.'), 'font' => t('تعذر تحميل ملف الخط.'),
  ]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var rt = 0, cur = 0, $ = function (s) { return document.querySelector(s); }, box = $('#bk-qc'), texts = [], art = null, bgi = null, fam = 'Aref Ruqaa', K = 'qc_prefs_<?= (int)ws('id') ?>';
  var P = ['size', 'bg', 'fg', 'fs', 'sig', 'dim', 'apos', 'asz'];
  function f(s) { var a = [].slice.call(arguments, 1), i = 0; return s.replace(/%s/g, function () { return a[i++]; }); }
  function open() { box.classList.remove('hidden'); box.setAttribute('aria-hidden', 'false'); }
  function close() { box.classList.add('hidden'); box.setAttribute('aria-hidden', 'true'); }
  $('#bk-qc-btn').onclick = open;
  box.querySelectorAll('[data-qcx]').forEach(function (x) { x.onclick = close; });
  try { var pr = JSON.parse(localStorage.getItem(K) || '{}'); P.forEach(function (k) { if (pr[k] != null) $('#qc-' + k).value = pr[k]; }); if (pr.font && pr.font !== '__own') { $('#qc-font').value = pr.font; fam = pr.font; } } catch (e) {}
  function save() { try { var o = { font: $('#qc-font').value }; P.forEach(function (k) { o[k] = $('#qc-' + k).value; }); localStorage.setItem(K, JSON.stringify(o)); } catch (e) {} }
  function sync() {
    $('#qc-bgv').textContent = $('#qc-bg').value; $('#qc-fgv').textContent = $('#qc-fg').value;
    $('#qc-dimw').classList.toggle('hidden', !bgi); $('#qc-bgimg-x').classList.toggle('hidden', !bgi);
    $('#qc-artw').classList.toggle('hidden', !art); $('#qc-art-x').classList.toggle('hidden', !art);
  }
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
    if (bgi) { // تغطية كاملة مع قص الزيادة
      var s = Math.max(W / bgi.width, H / bgi.height), bw = bgi.width * s, bh = bgi.height * s;
      ctx.drawImage(bgi, (W - bw) / 2, (H - bh) / 2, bw, bh);
      var d = +$('#qc-dim').value / 100; if (d > 0) { ctx.fillStyle = 'rgba(0,0,0,' + d + ')'; ctx.fillRect(0, 0, W, H); }
    }
    ctx.fillStyle = $('#qc-fg').value; ctx.direction = 'rtl'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.font = fs + 'px "' + fam + '"';
    var lines = wrap(ctx, text, W - pad * 2), lh = fs * 1.75;
    while (lines.length * lh > H * 0.6 && fs > 28) { fs -= 4; ctx.font = fs + 'px "' + fam + '"'; lh = fs * 1.75; lines = wrap(ctx, text, W - pad * 2); }
    var pos = $('#qc-apos').value, aw = 0, ah = 0;
    if (art) { aw = W * (+$('#qc-asz').value / 100); ah = art.height * (aw / art.width); if (ah > H * 0.3) { ah = H * 0.3; aw = art.width * (ah / art.height); } }
    var above = art && pos === 'above', blockH = lines.length * lh + (above ? ah + lh * 0.6 : 0), y = (H - blockH) / 2;
    if (above) { ctx.drawImage(art, (W - aw) / 2, y, aw, ah); y += ah + lh * 0.6; }
    if (art && pos === 'top') ctx.drawImage(art, (W - aw) / 2, H * 0.07, aw, ah);
    lines.forEach(function (l, i) { ctx.fillText(l, W / 2, y + lh * i + lh / 2); });
    var sig = $('#qc-sig').value.trim(), sy = H - H * 0.06;
    if (art && pos === 'bottom') { var ay = H - H * 0.07 - ah - (sig ? H * 0.05 : 0); ctx.drawImage(art, (W - aw) / 2, ay, aw, ah); }
    if (sig) { ctx.fillStyle = $('#qc-fg').value; ctx.font = '600 ' + Math.round(W * 0.024) + 'px Alexandria, sans-serif'; ctx.direction = 'ltr'; ctx.globalAlpha = .75; ctx.fillText(sig, W / 2, sy); ctx.globalAlpha = 1; }
  }
  function ready() { return document.fonts.load('62px "' + fam + '"', 'ضع').catch(function () {}); }
  function render() {
    save(); sync();
    var tk = ++rt, has = texts.length > 0;
    $('#qc-empty').classList.toggle('hidden', has); $('#qc-cv').classList.toggle('hidden', !has); $('#qc-go').disabled = !has;
    $('#qc-pos').textContent = (has ? cur + 1 : 0) + ' / ' + texts.length;
    if (!has) return;
    ready().then(function () { if (tk === rt) draw($('#qc-cv'), texts[cur]); });
  }
  function go(d) { if (!texts.length) return; cur = (cur + d + texts.length) % texts.length; render(); }
  $('#qc-prev').onclick = function () { go(-1); }; $('#qc-next').onclick = function () { go(1); };
  function img(input, set) {
    var fl = input.files[0]; if (!fl) { set(null); render(); return; }
    var im = new Image(); im.onload = function () { set(im); render(); }; im.src = URL.createObjectURL(fl);
  }
  $('#qc-file').onchange = function () {
    var fl = this.files[0]; if (!fl) return;
    fl.text().then(function (t) {
      texts = parse(t); cur = 0; var m = '';
      if (texts.length > 100) { texts = texts.slice(0, 100); m = ' ' + Q.s.max; }
      $('#qc-msg').textContent = texts.length ? f(Q.s.n, texts.length) + m : Q.s.none; render();
    });
  };
  $('#qc-font').onchange = function () { var own = this.value === '__own'; $('#qc-own').classList.toggle('hidden', !own); if (!own) { fam = this.value; render(); } };
  $('#qc-fontf').onchange = function () {
    var fl = this.files[0]; if (!fl) return;
    fl.arrayBuffer().then(function (buf) { return new FontFace('QCUser', buf).load(); }).then(function (ff) { document.fonts.add(ff); fam = 'QCUser'; render(); })
      .catch(function () { $('#qc-msg').textContent = Q.s.font; });
  };
  $('#qc-art').onchange = function () { img(this, function (v) { art = v; }); };
  $('#qc-bgimg').onchange = function () { img(this, function (v) { bgi = v; }); };
  $('#qc-art-x').onclick = function () { art = null; $('#qc-art').value = ''; render(); };
  $('#qc-bgimg-x').onclick = function () { bgi = null; $('#qc-bgimg').value = ''; render(); };
  P.forEach(function (k) { $('#qc-' + k).addEventListener('input', render); });
  sync();
  $('#qc-go').onclick = function () {
    var btn = this, out = [], errs = [], i = 0, cv = document.createElement('canvas');
    btn.disabled = true;
    ready().then(function next() {
      if (i >= texts.length) {
        btn.disabled = false;
        if (errs.length) $('#qc-msg').textContent = f(Q.s.fail, errs.join(' · '));
        if (out.length) { window.bkAddCards(out, $('#qc-cap').checked); close(); }
        return;
      }
      var base = i, part = texts.slice(i, i + 5); i += 5;
      $('#qc-msg').textContent = f(Q.s.up, Math.min(i, texts.length), texts.length);
      var blobs = [];
      part.reduce(function (p, t) { return p.then(function () { draw(cv, t); return new Promise(function (r) { cv.toBlob(function (b) { blobs.push(b); r(); }, 'image/png'); }); }); }, Promise.resolve()).then(function () {
        var fd = new FormData(); fd.append('_csrf', Q.csrf); fd.append('action', 'upload'); fd.append('folder', '');
        blobs.forEach(function (b, k) { fd.append('files[]', b, 'card-' + (base + k + 1) + '.png'); });
        return fetch(Q.post, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
      }).then(function (j) {
        (j.items || []).forEach(function (it, k) { var m = /card-(\d+)/.exec(it.name || ''), ix = m ? +m[1] - 1 : base + k; out.push({ id: it.id, name: it.name, text: texts[ix] || '' }); });
        if (j.errors && j.errors.length) errs = errs.concat(j.errors);
        next();
      }).catch(function (e) { errs.push(String(e && e.message || e)); next(); });
    });
  };
})();
</script>
