<?php
/** #98 عرض سعر / فاتورة من الصفقة: صفحة جاهزة للطباعة أو الحفظ PDF، والبنود والضريبة بتتعدل قبل الطباعة */
$wid = (int)ws('id');
$st = db()->prepare('SELECT d.*, l.name lname, l.company lcompany, l.email lemail, l.phone lphone, l.owner_id lowner FROM crm_deals d JOIN crm_leads l ON l.id = d.lead_id AND l.workspace_id = d.workspace_id WHERE d.id = ? AND d.workspace_id = ?');
$st->execute([(int)($_GET['deal'] ?? 0), $wid]); $d = $st->fetch();
if (!$d || (!can('crm.manage') && !is_ws_owner() && (int)$d['lowner'] && (int)$d['lowner'] !== (int)(current_user()['id'] ?? 0))) {
    http_response_code(404); $m = t('الصفقة غير موجودة أو لا تملك صلاحية فتحها.');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => $m], JSON_UNESCAPED_UNICODE)); }
    render(t('عرض سعر'), 'prospects', function () use ($m) { ?><div class="card"><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('wallet', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e($m) ?></div><div class="ds-state-actions"><a class="btn-primary" href="<?= e(url('prospects')) ?>"><?= e(t('العودة إلى العملاء')) ?></a></div></div></div><?php }); exit;
}
$isInv = ($_GET['t'] ?? '') === 'invoice';
$mt = function_exists('crm_mail_tpl') ? crm_mail_tpl() : ['color' => '#078A4C', 'logo' => '', 'footer' => ''];
$col = preg_match('/^#[0-9a-f]{6}$/i', (string)$mt['color']) ? $mt['color'] : '#078A4C';
$tax = min(100.0, max(0.0, (float)setting('crm_tax_' . $wid, '0')));
$no = ($isInv ? 'INV-' : 'Q-') . fmt_date((string)$d['created_at'], 'Y') . '-' . str_pad((string)$d['id'], 4, '0', STR_PAD_LEFT);
$today = new DateTime('now', new DateTimeZone(site_timezone()));
$valid = (clone $today)->modify('+14 days'); $canSave = can('crm.manage') || is_ws_owner();
$cur = (string)setting('crm_currency_' . $wid, '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') { /* الضريبة والعملة الافتراضية: إعداد للشركة كلها، للمدير فقط */
    $J = function (array $a, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); exit(json_encode($a, JSON_UNESCAPED_UNICODE)); };
    if (!$canSave) $J(['ok' => false, 'error' => t('الضريبة والعملة الافتراضية يغيّرها مدير العملاء فقط.')], 403);
    $tx = crm_num($_POST['tax'] ?? ''); if ($tx === false || (float)$tx > 100) $J(['ok' => false, 'error' => t('اكتب الضريبة رقمًا من 0 إلى 100.')], 422);
    $cr = trim(is_scalar($_POST['cur'] ?? '') ? (string)($_POST['cur'] ?? '') : ''); if (mb_strlen($cr) > 8 || preg_match('/[<>"\d]/', $cr)) $J(['ok' => false, 'error' => t('اكتب رمز العملة، مثل SAR.')], 422);
    save_setting('crm_tax_' . $wid, (string)(float)$tx); save_setting('crm_currency_' . $wid, $cr); log_activity('crm.doc_defaults', (float)$tx . '% ' . $cr);
    $J(['ok' => true]);
}
$nf = function ($v) { $x = number_format((float)$v, 3, '.', ''); return rtrim(rtrim($x, '0'), '.'); };
$dItems = array_values(array_filter(json_decode((string)setting('crm_deal_items_' . (int)$d['id'], ''), true) ?: [], 'is_array')) ?: [['t' => (string)$d['title'], 'q' => 1, 'p' => (float)$d['value']]];
header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: private, no-store'); header('Referrer-Policy: same-origin'); /* بيانات عميل: لا تُخزَّن ولا تُفهرس */
$title = ($isInv ? t('فاتورة') : t('عرض سعر')) . ' ' . $no;
?><!doctype html>
<html lang="<?= is_rtl() ? 'ar' : 'en' ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?= e($title . ' - ' . $d['lname']) ?></title>
<style>
@font-face{font-family:Alexandria;src:url(assets/fonts/alexandria.ttf) format('truetype');font-weight:400 700;font-display:swap}
:root{--c:<?= e($col) ?>;--ci:<?= function_exists('pub_ink') ? pub_ink($col) : '#fff' ?>}*{box-sizing:border-box}[hidden]{display:none!important}body{margin:0;background:#EEF6F2;font-family:Alexandria,Tahoma,Arial,sans-serif;color:#081510;font-size:14px}
.bar{position:sticky;top:0;z-index:5;display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:center;padding:10px;background:#081510;color:#DDE5E0;font-size:13px}
.bar button,.bar a{border:0;border-radius:10px;padding:8px 14px;font:inherit;cursor:pointer;background:#1B2A24;color:#DDE5E0;text-decoration:none}.bar button,.bar a{min-height:36px}.bar :focus-visible,.sheet button:focus-visible{outline:2px solid #F59E0B;outline-offset:2px}.bar .p{background:var(--c);color:var(--ci);font-weight:600}
.bar input{width:72px;min-height:36px;border-radius:8px;border:1px solid #2C3A33;background:#0B2217;color:#fff;padding:6px 8px;font:inherit;text-align:center}
.sheet{max-width:820px;margin:24px auto;background:#fff;border-radius:16px;box-shadow:0 10px 40px -15px rgba(8,21,16,.3);overflow:hidden}
.hd{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;padding:28px 32px;border-top:6px solid var(--c)}
.hd h1{margin:0;font-size:28px;color:var(--c)}.muted{color:#5C6862;font-size:12px}.logo{max-height:52px;max-width:180px}
.two{display:grid;grid-template-columns:1fr 1fr;gap:16px;padding:0 32px 18px}.box{background:#F6F8F6;border-radius:12px;padding:12px 14px}.box b{display:block;margin-bottom:4px}
table{width:calc(100% - 64px);margin:0 32px;border-collapse:collapse}th{background:#F0F4F1;color:#424E48;font-weight:600;font-size:12px;padding:10px;text-align:start}td{padding:10px;border-bottom:1px solid #F0F4F1;vertical-align:top}
[contenteditable]{unicode-bidi:plaintext}[contenteditable]:empty:before{content:attr(data-ph);color:#8C9992}[contenteditable]:focus-visible{outline:2px solid #F59E0B}td[contenteditable],span[contenteditable]{outline:none;border-radius:6px}td[contenteditable]:hover,td[contenteditable]:focus,span[contenteditable]:hover,span[contenteditable]:focus{background:#fffbeb;box-shadow:inset 0 0 0 1px #fcd34d}
.num{text-align:end;white-space:nowrap;font-variant-numeric:tabular-nums}.x{border:0;background:none;color:#5C6862;min-width:28px;min-height:28px;cursor:pointer;font-size:16px}.x:hover{color:#dc2626}
.add{margin:8px 32px 0;border:1px dashed #CCD7D0;background:none;border-radius:10px;padding:6px 12px;color:#424E48;cursor:pointer;font:inherit}
.tot{margin-block:18px 0;margin-inline:auto 32px;width:300px;max-width:calc(100% - 64px)}.tot div{display:flex;justify-content:space-between;padding:6px 0}.tot .g{border-top:2px solid var(--c);margin-top:4px;padding-top:10px;font-size:18px;font-weight:700;color:var(--c)}
.ft{padding:22px 32px 28px;color:#5C6862;font-size:12px;white-space:pre-line}
dialog{border:0;border-radius:16px;padding:22px;max-width:min(380px,calc(100vw - 32px));font:inherit;color:#081510;background:#fff;box-shadow:0 20px 60px rgba(8,21,16,.35)}dialog::backdrop{background:rgba(8,21,16,.5)}dialog p{margin:0 0 18px;font-size:15px;line-height:1.7}dialog div{display:flex;gap:8px;justify-content:flex-end}dialog button{min-height:40px;border-radius:10px;padding:8px 16px;font:inherit;cursor:pointer;border:1px solid #CCD7D0;background:#fff;color:#081510}dialog .d{border-color:#b91c1c;background:#b91c1c;color:#fff;font-weight:600}
@page{size:A4;margin:12mm}@media print{*{-webkit-print-color-adjust:exact;print-color-adjust:exact}tr,.tot,.ft{break-inside:avoid}thead{display:table-header-group}[contenteditable]:empty:before{content:none}body{background:#fff}.bar,.x,.add{display:none!important}.sheet{box-shadow:none;margin:0;border-radius:0;max-width:none}td[contenteditable]:hover,span[contenteditable]:hover{background:none;box-shadow:none}}
@media (max-width:640px){.two{grid-template-columns:1fr}.hd{flex-direction:column}.hd>div{text-align:start!important}.hd,.two{padding-inline:16px}table{width:calc(100% - 16px);margin:0 8px}td,th{padding:8px 4px}.add,.tot{margin-inline:16px}.tot{width:auto;max-width:none}.ft{padding-inline:16px}}
</style></head><body>
<div class="bar" role="toolbar" aria-label="<?= e(t('أدوات المستند')) ?>">
  <a href="<?= e(url('prospects', ['lead' => (int)$d['lead_id']])) ?>"><?= e(t('العودة إلى العميل')) ?></a>
  <button type="button" class="p" id="print"><?= e(t('اطبع / احفظ PDF')) ?></button>
  <label><?= e(t('الضريبة %')) ?> <input id="tax" value="<?= e($nf($tax)) ?>" inputmode="decimal" maxlength="6" dir="ltr"></label>
  <label><?= e(t('العملة')) ?> <input id="cur" value="<?= e($cur) ?>" maxlength="8" placeholder="SAR"></label>
  <a href="<?= e(url('crm_doc', ['deal' => (int)$d['id'], 't' => $isInv ? 'quote' : 'invoice'])) ?>"><?= e($isInv ? t('اعرضه كعرض سعر') : t('اعرضه كفاتورة')) ?></a>
  <button type="button" id="reset" hidden><?= e(t('استعادة الأصل')) ?></button>
  <span class="muted" style="color:#B4C0BA"><?= e(t('اضغط على أي نص في الورقة لتعديله. تُحفظ تعديلاتك على هذا الجهاز.')) ?></span><span id="msg" role="status" aria-live="polite"></span>
</div>
<div class="sheet">
  <div class="hd">
    <div><?php if (preg_match('~^https://~i', (string)$mt['logo'])): ?><img class="logo" src="<?= e($mt['logo']) ?>" alt="<?= e((string)(ws('name') ?? '')) ?>"><?php else: ?><b style="font-size:20px"><?= e((string)(ws('name') ?? '')) ?></b><?php endif; ?>
      <div class="muted" contenteditable="true" data-k="from" data-ph="<?= e(t('العنوان والسجل التجاري والرقم الضريبي')) ?>" style="margin-top:6px;white-space:pre-line"><?= e((string)($mt['footer'] ?? '')) ?></div></div>
    <div style="text-align:end"><h1><?= e($isInv ? t('فاتورة') : t('عرض سعر')) ?></h1>
      <div class="muted"><?= e(t('رقم المستند')) ?>: <span contenteditable="true" data-k="no"><?= e($no) ?></span></div>
      <div class="muted"><?= e(t('التاريخ')) ?>: <span contenteditable="true" data-k="date"><?= e($today->format('d/m/Y')) ?></span></div>
      <?php if (!$isInv): ?><div class="muted"><?= e(t('صالح حتى')) ?>: <span contenteditable="true" data-k="valid"><?= e($valid->format('d/m/Y')) ?></span></div><?php endif; ?></div>
  </div>
  <div class="two">
    <div class="box"><b><?= e($isInv ? t('الفاتورة إلى') : t('مقدم إلى')) ?></b><span contenteditable="true" data-k="to"><?= e((string)$d['lname']) ?></span><br><span class="muted" contenteditable="true" data-k="to2"><?= e(trim((string)$d['lcompany'] . ' · ' . (string)($d['lemail'] ?: $d['lphone']), ' ·')) ?></span></div>
    <div class="box"><b><?= e(t('بخصوص')) ?></b><span contenteditable="true" data-k="about"><?= e((string)$d['title']) ?></span></div>
  </div>
  <table id="items"><thead><tr><th style="width:50%"><?= e(t('البند')) ?></th><th class="num"><?= e(t('الكمية')) ?></th><th class="num"><?= e(t('السعر')) ?></th><th class="num"><?= e(t('الإجمالي')) ?></th><th style="width:28px" aria-label="<?= e(t('حذف')) ?>"></th></tr></thead>
    <tbody><?php foreach ($dItems as $it): ?><tr><td contenteditable="true" data-d data-ph="<?= e(t('وصف البند')) ?>"><?= e((string)($it['t'] ?? '')) ?></td><td class="num" contenteditable="true" inputmode="decimal" data-q><?= e($nf($it['q'] ?? 1)) ?></td><td class="num" contenteditable="true" inputmode="decimal" data-p><?= e($nf($it['p'] ?? 0)) ?></td><td class="num" data-t></td><td><button type="button" class="x" title="<?= e(t('احذف البند')) ?>" aria-label="<?= e(t('احذف البند')) ?>">✕</button></td></tr><?php endforeach; ?></tbody></table>
  <button type="button" class="add" id="add">+ <?= e(t('بند')) ?></button>
  <div class="tot"><div><span><?= e(t('المجموع')) ?></span><span id="sub" class="num"></span></div><div><span><?= e(t('الضريبة')) ?> (<span id="taxp"></span>%)</span><span id="taxv" class="num"></span></div><div class="g"><span><?= e(t('الإجمالي المطلوب')) ?></span><span id="grand" class="num"></span></div></div>
  <div class="ft" contenteditable="true" data-k="ft"><?= e($isInv ? t("شكرًا لتعاملك معنا.\nطريقة الدفع: تحويل بنكي.") : t("الأسعار صالحة لمدة 14 يومًا من تاريخ العرض.\nلأي استفسار تواصل معنا.")) ?></div>
</div>
<dialog id="rdlg" aria-labelledby="rq"><p id="rq"><?= e(t('هل تريد حذف تعديلاتك واستعادة المستند الأصلي؟')) ?></p><div><button type="button" id="rno"><?= e(t('إلغاء')) ?></button><button type="button" class="d" id="ryes"><?= e(t('استعادة الأصل')) ?></button></div></dialog>
<script>
(function () {
  var C = <?= json_encode(['csrf' => csrf_token(), 'save' => $canSave, 'k' => 'crmdoc-' . $wid . '-' . (int)($_SESSION['uid'] ?? current_user()['id'] ?? 0) . '-' . (int)$d['id'], 't' => $isInv ? 'i' : 'q', 'saved' => t('حُفظ ✓'), 'err' => t('تعذّر الحفظ. حاول مرة أخرى.'), 'bad' => t('راجع الأرقام المظللة: الكمية والسعر والضريبة أرقام موجبة فقط.')], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
  var $ = function (i) { return document.getElementById(i); }, tb = document.querySelector('#items tbody'), tax = $('tax'), cur = $('cur'), msg = $('msg'), mt, tpl = tb.rows[0].cloneNode(true);
  tpl.cells[0].textContent = ''; tpl.querySelector('[data-q]').textContent = '1'; tpl.querySelector('[data-p]').textContent = '0';
  function say(m) { msg.textContent = m; clearTimeout(mt); mt = setTimeout(function () { msg.textContent = ''; }, 5000); }
  // أرقام عربية، «٫» عشرية، وفواصل آلاف. غير الصحيح = null ويُظلَّل بدل أن يُحسب خطأً
  function n(v) { v = String(v).replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }).replace(/٫/g, '.').replace(/[٬،]/g, ',').replace(/\s/g, ''); if (v === '') return 0;
    if (/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(v)) v = v.replace(/,/g, ''); else if (/^\d+,\d{1,3}$/.test(v)) v = v.replace(',', '.'); return /^(\d+\.?\d*|\.\d+)$/.test(v) ? parseFloat(v) : null; }
  function dp() { return /^(KWD|BHD|OMR|JOD|TND|LYD|IQD|د\.?ك|د\.?ب|ر\.?ع)/i.test(cur.value.trim()) ? 3 : 2; } // عملات بثلاث خانات عشرية
  function rd(x) { var p = Math.pow(10, dp()); return Math.round((x + Number.EPSILON) * p) / p; }
  function f(x) { return x.toLocaleString('en-US', { minimumFractionDigits: dp(), maximumFractionDigits: dp() }) + (cur.value.trim() ? '\u00a0' + cur.value.trim() : ''); }
  var ok = true;
  function mark(el, bad) { el.style.boxShadow = bad ? 'inset 0 0 0 2px #dc2626' : ''; el.setAttribute('aria-invalid', bad ? 'true' : 'false'); if (bad) ok = false; }
  function calc() { ok = true; var s = 0; [].forEach.call(tb.rows, function (r) { var q = r.querySelector('[data-q]'), p = r.querySelector('[data-p]'), a = n(q.textContent), b = n(p.textContent); mark(q, a === null); mark(p, b === null);
      var t = rd((a || 0) * (b || 0)); r.querySelector('[data-t]').textContent = f(t); s = rd(s + t); r.querySelector('.x').hidden = tb.rows.length < 2; }); // المجموع = جمع السطور المعروضة
    var tp = n(tax.value), bad = tp === null || tp > 100; mark(tax, bad); tp = bad ? 0 : tp; var tv = rd(s * tp / 100); $('sub').textContent = f(s); $('taxp').textContent = tp; $('taxv').textContent = f(tv); $('grand').textContent = f(rd(s + tv)); }
  // المسودة على هذا الجهاز: البنود مشتركة بين العرض والفاتورة، والنصوص لكل مستند
  function get(k) { try { return JSON.parse(localStorage.getItem(C.k + k) || 'null'); } catch (e) { return null; } }
  function put(k, v) { try { localStorage.setItem(C.k + k, JSON.stringify(v)); $('reset').hidden = false; } catch (e) {} }
  function keep() { put('-rows', [].map.call(tb.rows, function (r) { return [r.cells[0].innerText, r.cells[1].textContent, r.cells[2].textContent]; }));
    var o = {}; document.querySelectorAll('[data-k]').forEach(function (x) { o[x.dataset.k] = x.innerText; }); put('-' + C.t, o); if (!C.save) put('-m', { tax: tax.value, cur: cur.value }); }
  var rows = get('-rows'), txt = get('-' + C.t), mny = C.save ? null : get('-m');
  if (rows && rows.length) { tb.innerHTML = ''; rows.forEach(function (x) { var r = tpl.cloneNode(true); for (var i = 0; i < 3; i++) r.cells[i].textContent = x[i]; tb.appendChild(r); }); }
  if (txt) document.querySelectorAll('[data-k]').forEach(function (x) { if (txt[x.dataset.k] != null) x.innerText = txt[x.dataset.k]; });
  if (mny) { tax.value = mny.tax; cur.value = mny.cur; }
  $('reset').hidden = !(rows || txt || mny);
  $('reset').addEventListener('click', function () { $('rdlg').showModal(); $('rno').focus(); }); $('rno').addEventListener('click', function () { $('rdlg').close(); });
  $('ryes').addEventListener('click', function () { try { ['-rows', '-i', '-q', '-m'].forEach(function (k) { localStorage.removeItem(C.k + k); }); } catch (e) {} location.reload(); });
  document.querySelector('.sheet').addEventListener('input', function () { calc(); keep(); });
  tax.addEventListener('input', calc); cur.addEventListener('input', calc);
  document.addEventListener('paste', function (e) { var x = e.target.closest && e.target.closest('[contenteditable]'); if (!x) return; e.preventDefault(); document.execCommand('insertText', false, (e.clipboardData.getData('text/plain') || '').replace(x.matches('td,span') ? /\s*\n\s*/g : /\r/g, x.matches('td,span') ? ' ' : '')); }); // نص فقط: اللصق المنسّق كان يكسر الورقة
  document.addEventListener('drop', function (e) { if (e.target.closest && e.target.closest('[contenteditable]')) e.preventDefault(); });
  tb.addEventListener('keydown', function (e) { if (e.key !== 'Enter' || !e.target.matches('[data-q],[data-p]')) return; e.preventDefault(); $('add').click(); });
  tb.addEventListener('click', function (e) { if (!e.target.closest('.x') || tb.rows.length < 2) return; e.target.closest('tr').remove(); calc(); keep(); $('add').focus(); });
  $('add').addEventListener('click', function () { var r = tpl.cloneNode(true); tb.appendChild(r); r.cells[0].focus(); calc(); keep(); });
  $('print').addEventListener('click', function () { calc(); if (!ok) return say(C.bad); window.print(); });
  function save() { calc(); if (!C.save) return keep(); if (tax.getAttribute('aria-invalid') === 'true') return say(C.bad);
    var fd = new FormData(); fd.append('tax', tax.value); fd.append('cur', cur.value.trim()); fd.append('_csrf', C.csrf); fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).then(function (j) { say(j.ok ? C.saved : j.error || C.err); }).catch(function () { say(C.err); }); }
  tax.addEventListener('change', save); cur.addEventListener('change', save);
  calc();
})();
</script>
</body></html>
<?php exit;
