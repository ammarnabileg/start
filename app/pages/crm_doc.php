<?php
/** #98 عرض سعر / فاتورة من الصفقة: صفحة جاهزة للطباعة أو الحفظ PDF، والبنود والضريبة بتتعدل قبل الطباعة */
$wid = (int)ws('id');
$st = db()->prepare('SELECT d.*, l.name lname, l.company lcompany, l.email lemail, l.phone lphone, l.owner_id lowner FROM crm_deals d JOIN crm_leads l ON l.id = d.lead_id AND l.workspace_id = d.workspace_id WHERE d.id = ? AND d.workspace_id = ?');
$st->execute([(int)($_GET['deal'] ?? 0), $wid]); $d = $st->fetch();
if (!$d || !crm_can_see(['owner_id' => (int)$d['lowner']])) {
    http_response_code(404); $m = t('الصفقة غير موجودة أو لا تملك صلاحية فتحها.');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => $m], JSON_UNESCAPED_UNICODE)); }
    render(t('عرض سعر'), 'prospects', function () use ($m) { ?><div class="card"><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('wallet', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e($m) ?></div><div class="ds-state-actions"><a class="btn-primary" href="<?= e(url('prospects')) ?>"><?= e(t('العودة إلى العملاء')) ?></a></div></div></div><?php }); exit;
}
$isInv = ($_GET['t'] ?? '') === 'invoice';
$mt = function_exists('crm_mail_tpl') ? crm_mail_tpl() : ['color' => '#078248', 'logo' => '', 'footer' => ''];
$col = preg_match('/^#[0-9a-f]{6}$/i', (string)$mt['color']) ? $mt['color'] : '#078248';
$tax = min(100.0, max(0.0, (float)setting('crm_tax_' . $wid, '0')));
$no = ($isInv ? 'INV-' : 'Q-') . fmt_date((string)$d['created_at'], 'Y') . '-' . str_pad((string)$d['id'], 4, '0', STR_PAD_LEFT);
$today = new DateTime('now', new DateTimeZone(site_timezone()));
$valid = (clone $today)->modify('+14 days'); $canSave = can('crm.manage') || is_ws_owner();
$cur = (string)setting('crm_currency_' . $wid, '');
$dk = 'crm_doc_' . (int)$d['id']; $S = json_decode((string)setting($dk, ''), true); $S = is_array($S) ? $S : []; // النسخة المحفوظة مع الصفقة: البنود مشتركة، والنصوص والتواريخ لكل مستند
$canDoc = crm_can_edit(['owner_id' => (int)$d['lowner']]); // من يرى الكل دون إدارة يقرأ المستند ولا يغيّره
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['doc'])) {
    $J = function (array $a, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); exit(json_encode($a, JSON_UNESCAPED_UNICODE)); };
    if (!$canDoc) $J(['ok' => false, 'error' => t('مش مسموحلك تعدّل العميل ده.')], 403);
    $in = is_string($_POST['doc']) && strlen($_POST['doc']) <= 200000 ? json_decode($_POST['doc'], true) : null; if (!is_array($in) || !is_array($in['rows'] ?? null) || !is_array($in['txt'] ?? null)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 422);
    $s1 = function ($v, int $m) { return mb_substr(trim((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', is_scalar($v) ? (string)$v : '')), 0, $m); };
    $rows = []; $blank = []; foreach (array_slice($in['rows'], 0, 200) as $r) { if (!is_array($r)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 422); $q = is_numeric($r[1] ?? null) ? (float)$r[1] : -1; $p = is_numeric($r[2] ?? null) ? (float)$r[2] : -1; if ($q < 0 || $p < 0 || $q > 1e12 || $p > 1e12) $J(['ok' => false, 'error' => t('راجع الأرقام المظللة: الكمية والسعر والضريبة أرقام موجبة فقط.')], 422); $n0 = $s1($r[0] ?? '', 1000); if ($n0 === '') { if ($p > 0) $J(['ok' => false, 'error' => t('اكتب وصف كل بند له سعر.')], 422); continue; } $rows[] = [$n0, $q, $p]; } // البند الفارغ كله لا يُحفظ
    if (!$rows) $J(['ok' => false, 'error' => t('أضف بندًا واحدًا على الأقل.')], 422);
    $dc = is_array($in['disc'] ?? null) ? $in['disc'] : null; if ($dc) { $dv = is_numeric($dc[1] ?? null) ? (float)$dc[1] : -1; $dy = ($dc[0] ?? '') === 'p' ? 'p' : 'a'; if ($dv < 0 || $dv > ($dy === 'p' ? 100 : 1e12)) $J(['ok' => false, 'error' => t('اكتب الخصم مبلغًا موجبًا أو نسبة من 0 إلى 100.')], 422); $dc = $dv > 0 ? [$dy, $dv] : null; }
    $tx = is_numeric($in['tax'] ?? null) ? (float)$in['tax'] : -1; if ($tx < 0 || $tx > 100) $J(['ok' => false, 'error' => t('اكتب الضريبة رقمًا من 0 إلى 100.')], 422);
    $cr = $s1($in['cur'] ?? '', 8); if (preg_match('/[<>"\d]/', $cr)) $J(['ok' => false, 'error' => t('اكتب رمز العملة، مثل SAR.')], 422);
    $txt = []; foreach (['from', 'no', 'date', 'valid', 'to', 'to2', 'about', 'ft'] as $k) if (isset($in['txt'][$k])) $txt[$k] = $s1($in['txt'][$k], $k === 'ft' || $k === 'from' ? 3000 : 300);
    $lk = substr('crmdoc_' . $wid . '_' . (int)$d['id'], 0, 60); $g = db()->prepare('SELECT GET_LOCK(?, 5)'); $g->execute([$lk]); if ((string)$g->fetchColumn() !== '1') $J(['ok' => false, 'error' => t('زميل يحفظ المستند الآن. أعد المحاولة بعد لحظات.')], 409);
    $q = db()->prepare('SELECT value FROM settings WHERE name = ?'); $q->execute([$dk]); $S = json_decode((string)$q->fetchColumn(), true) ?: [];
    if ((int)($S['rev'] ?? 0) !== (int)($in['rev'] ?? 0) && empty($in['force'])) $J(['ok' => false, 'conflict' => 1, 'rev' => (int)($S['rev'] ?? 0), 'error' => t('حفظ زميل نسخة أحدث من هذا المستند.')], 409);
    $ok = $isInv ? 'q' : 'i'; $both = isset($S['t'][$ok]) && json_encode([$S['rows'] ?? [], (float)($S['tax'] ?? 0), $S['disc'] ?? null]) !== json_encode([$rows, $tx, $dc]); // البنود مشتركة بين المستندين
    $S = ['rev' => (int)($S['rev'] ?? 0) + 1, 'by' => (string)(current_user()['name'] ?? ''), 'at' => date('Y-m-d H:i:s'), 'rows' => $rows, 'tax' => $tx, 'disc' => $dc, 'dv' => (float)$d['value'], 'cur' => $cr, 't' => [$isInv ? 'i' : 'q' => $txt] + (array)($S['t'] ?? [])];
    save_setting($dk, json_encode($S, JSON_UNESCAPED_UNICODE)); log_activity('crm.doc_save', (string)($txt['no'] ?? $no)); $J(['ok' => true, 'rev' => $S['rev'], 'note' => $both ? ($isInv ? t('البنود مشتركة: تغيّر عرض السعر المحفوظ أيضًا.') : t('البنود مشتركة: تغيّرت الفاتورة المحفوظة أيضًا.')) : '']);
}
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
$X = (array)($S['t'][$isInv ? 'i' : 'q'] ?? []); if ($S) { $dItems = array_map(function ($r) { return ['t' => $r[0], 'q' => $r[1], 'p' => $r[2]]; }, $S['rows']); $tax = (float)$S['tax']; $cur = (string)$S['cur']; }
$disc = is_array($S['disc'] ?? null) ? $S['disc'] : null; $dsub = 0.0; foreach ($dItems as $r) $dsub += (float)($r['q'] ?? 1) * (float)($r['p'] ?? 0);
$dnet = $dsub - ql_disc($disc, $dsub, 3); $val = (float)$d['value']; $near = function (float $a) use ($val) { return abs($a - $val) < 0.02; };
$old = $S && $val > 0 && (isset($S['dv']) ? abs((float)$S['dv'] - $val) > 0.004 : !$near($dsub)) && !$near($dnet) && !$near($dnet * (1 + $tax / 100)); // تغيرت قيمة الصفقة بعد حفظ المستند
$xv = function (string $k, string $def) use ($X) { return (string)($X[$k] ?? $def); };
header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: private, no-store'); header('Referrer-Policy: same-origin'); /* بيانات عميل: لا تُخزَّن ولا تُفهرس */
$title = ($isInv ? t('فاتورة') : t('عرض سعر')) . ' ' . $no;
?><!doctype html>
<html lang="<?= is_rtl() ? 'ar' : 'en' ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?= e($title . ' - ' . $d['lname']) ?></title>
<style>
@font-face{font-family:Alexandria;src:url(assets/fonts/alexandria/alexandria-arabic.woff2) format('woff2');font-weight:400 700;font-display:swap;unicode-range:U+0600-06FF,U+0750-077F,U+0870-08FF,U+200C-200E,U+2010-2011,U+FB50-FDFF,U+FE70-FEFC}
@font-face{font-family:Alexandria;src:url(assets/fonts/alexandria/alexandria-latin.woff2) format('woff2');font-weight:400 700;font-display:swap;unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02DC,U+0304-0329,U+2000-200B,U+200F,U+2012-206F,U+20AC,U+2122,U+2191-2215,U+FEFF,U+FFFD}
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
#more{display:none}.stale{max-width:820px;margin:16px auto 0;display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;justify-content:space-between;background:#FFF4E0;color:#6B3A00;border-radius:12px;padding:12px 16px}.stale button{border:0;border-radius:10px;background:#6B3A00;color:#fff;min-height:40px;padding:8px 16px;font:inherit;cursor:pointer}.bar select{min-height:36px;border-radius:8px;border:1px solid #2C3A33;background:#0B2217;color:#fff;font:inherit;padding:4px 6px}
@media screen and (prefers-color-scheme:dark){body{background:#0B1310}.bar{border-bottom:1px solid #26352E}}@media print{.stale{display:none!important}}
@media (max-width:640px){.bar{position:static;justify-content:flex-start}.bar .sec{display:none}.bar.open .sec{display:inline-flex;align-items:center;gap:6px}.bar.open .muted.sec{display:block}#more{display:inline-block}.bar button,.bar a{min-height:44px}.bar input,.bar select{font-size:16px;min-height:44px}.x{min-width:40px;min-height:40px}.stale{margin:10px 8px 0}.two{grid-template-columns:1fr}.hd{flex-direction:column}.hd>div{text-align:start!important}.hd,.two{padding-inline:16px}table{width:calc(100% - 16px);margin:0 8px}td,th{padding:8px 4px}.add,.tot{margin-inline:16px}.tot{width:auto;max-width:none}.ft{padding-inline:16px}}
</style></head><body>
<div class="bar" role="toolbar" aria-label="<?= e(t('أدوات المستند')) ?>">
  <a href="<?= e(url('prospects', ['lead' => (int)$d['lead_id']])) ?>"><?= e(t('العودة إلى العميل')) ?></a>
  <button type="button" class="p" id="print"><?= e(t('اطبع / احفظ PDF')) ?></button><button type="button" id="save"<?= $canDoc ? '' : ' hidden style="display:none"' ?>><?= e(t('حفظ مع الصفقة')) ?></button><button type="button" id="more" aria-expanded="false"><?= e(t('المزيد')) ?></button>
  <label class="sec"><?= e(t('الخصم')) ?> <input id="disc" value="<?= e($disc ? $nf($disc[1]) : '') ?>" inputmode="decimal" maxlength="14" dir="ltr" placeholder="0"><select id="dy" aria-label="<?= e(t('نوع الخصم')) ?>"><option value="p">%</option><option value="a"<?= $disc && $disc[0] === 'a' ? ' selected' : '' ?>><?= e(t('مبلغ')) ?></option></select></label>
  <label class="sec"><?= e(t('الضريبة %')) ?> <input id="tax" value="<?= e($nf($tax)) ?>" inputmode="decimal" maxlength="6" dir="ltr"></label>
  <label class="sec"><?= e(t('العملة')) ?> <input id="cur" value="<?= e($cur) ?>" maxlength="8" placeholder="SAR"></label>
  <a class="sec" href="<?= e(url('crm_doc', ['deal' => (int)$d['id'], 't' => $isInv ? 'quote' : 'invoice'])) ?>"><?= e($isInv ? t('اعرضه كعرض سعر') : t('اعرضه كفاتورة')) ?></a>
  <?php if (!$isInv): ?><a class="sec" href="<?= e(url('quote', ['deal' => (int)$d['id']])) ?>"><?= e(t('رابط تفاعلي للعميل')) ?></a><?php endif; ?>
  <?php if ($canSave): ?><button type="button" class="sec" id="defs"><?= e(t('اجعل الضريبة والعملة افتراضيتين')) ?></button><?php endif; ?>
  <button type="button" id="reset" hidden><?= e(t('تراجع عن غير المحفوظ')) ?></button>
  <span class="muted sec" style="color:#B4C0BA"><?= e(t('اضغط على أي نص في الورقة لتعديله، ثم احفظ ليراها زملاؤك.')) ?> <span id="st"><?= e($S ? t('آخر حفظ: %s، %s', (string)$S['by'], fmt_date((string)$S['at'], 'd/m/Y H:i')) : t('لم يُحفظ بعد. يثبت التاريخ ومدة الصلاحية عند أول حفظ.')) ?></span></span><?php if ($isInv): ?><b style="color:#FCD34D"><?= e(t('هذا مستند داخلي، وليس فاتورة ضريبية إلكترونية معتمدة.')) ?></b><?php endif; ?><span id="msg" role="status" aria-live="polite"></span>
</div>
<?php if ($old): ?><div class="stale" role="status"><span><?= e(t('قيمة الصفقة الآن %s، ومجموع المستند المحفوظ %s.', "\u{2066}" . ql_money($val, $cur) . "\u{2069}", "\u{2066}" . ql_money($dnet, $cur) . "\u{2069}")) ?><?= count($dItems) > 1 ? ' ' . e(t('راجع أسعار البنود.')) : '' ?></span><?php if (count($dItems) === 1): ?><button type="button" id="upd"><?= e(t('حدّث السعر من الصفقة')) ?></button><?php endif; ?></div><?php endif; ?>
<div class="sheet">
  <div class="hd">
    <div><?php if (preg_match('~^https://~i', (string)$mt['logo'])): ?><img class="logo" src="<?= e($mt['logo']) ?>" alt="<?= e((string)(ws('name') ?? '')) ?>"><?php else: ?><b style="font-size:20px"><?= e((string)(ws('name') ?? '')) ?></b><?php endif; ?>
      <div class="muted" contenteditable="true" data-k="from" data-ph="<?= e(t('العنوان والسجل التجاري والرقم الضريبي')) ?>" style="margin-top:6px;white-space:pre-line"><?= e($xv('from', (string)($mt['footer'] ?? ''))) ?></div></div>
    <div style="text-align:end"><h1><?= e($isInv ? t('فاتورة') : t('عرض سعر')) ?></h1>
      <div class="muted"><?= e(t('رقم المستند')) ?>: <span contenteditable="true" data-k="no"><?= e($xv('no', $no)) ?></span></div>
      <div class="muted"><?= e(t('التاريخ')) ?>: <span contenteditable="true" data-k="date"><?= e($xv('date', $today->format('d/m/Y'))) ?></span></div>
      <?php if (!$isInv): ?><div class="muted"><?= e(t('صالح حتى')) ?>: <span contenteditable="true" data-k="valid"><?= e($xv('valid', $valid->format('d/m/Y'))) ?></span></div><?php endif; ?></div>
  </div>
  <div class="two">
    <div class="box"><b><?= e($isInv ? t('الفاتورة إلى') : t('مقدم إلى')) ?></b><span contenteditable="true" data-k="to"><?= e($xv('to', (string)$d['lname'])) ?></span><br><span class="muted" contenteditable="true" data-k="to2"><?= e($xv('to2', utrim((string)$d['lcompany'] . ' · ' . (string)($d['lemail'] ?: $d['lphone']), ' ·'))) ?></span></div>
    <div class="box"><b><?= e(t('بخصوص')) ?></b><span contenteditable="true" data-k="about"><?= e($xv('about', (string)$d['title'])) ?></span></div>
  </div>
  <table id="items"><thead><tr><th style="width:50%"><?= e(t('البند')) ?></th><th class="num"><?= e(t('الكمية')) ?></th><th class="num"><?= e(t('السعر')) ?></th><th class="num"><?= e(t('الإجمالي')) ?></th><th style="width:28px" aria-label="<?= e(t('حذف')) ?>"></th></tr></thead>
    <tbody><?php foreach ($dItems as $it): ?><tr><td contenteditable="true" role="textbox" aria-multiline="true" aria-label="<?= e(t('وصف البند')) ?>" data-d data-ph="<?= e(t('وصف البند')) ?>"><?= e((string)($it['t'] ?? '')) ?></td><td class="num" contenteditable="true" role="textbox" aria-label="<?= e(t('الكمية')) ?>" inputmode="decimal" data-q><?= e($nf($it['q'] ?? 1)) ?></td><td class="num" contenteditable="true" role="textbox" aria-label="<?= e(t('السعر')) ?>" inputmode="decimal" data-p><?= e($nf($it['p'] ?? 0)) ?></td><td class="num" data-t></td><td><button type="button" class="x" title="<?= e(t('احذف البند')) ?>" aria-label="<?= e(t('احذف البند')) ?>">✕</button></td></tr><?php endforeach; ?></tbody></table>
  <button type="button" class="add" id="add">+ <?= e(t('بند')) ?></button>
  <div class="tot"><div><span><?= e(t('المجموع')) ?></span><span id="sub" class="num"></span></div><div id="drow" hidden><span><?= e(t('الخصم')) ?><span id="dp"></span></span><span id="dval" class="num"></span></div><div><span><?= e(t('الضريبة')) ?> (<span id="taxp"></span>%)</span><span id="taxv" class="num"></span></div><div class="g"><span><?= e(t('الإجمالي المطلوب')) ?></span><span id="grand" class="num"></span></div></div>
  <div class="ft" contenteditable="true" data-k="ft"><?= e(isset($X['ft']) ? (string)$X['ft'] : ($isInv ? t("شكرًا لتعاملك معنا.\nطريقة الدفع: تحويل بنكي.") : t("الأسعار صالحة حتى التاريخ المذكور أعلاه.\nلأي استفسار تواصل معنا."))) ?></div>
</div>
<dialog id="rdlg" aria-labelledby="rq"><p id="rq"><?= e(t('هل تريد حذف تعديلاتك غير المحفوظة والعودة إلى آخر نسخة محفوظة؟')) ?></p><div><button type="button" id="rno"><?= e(t('إلغاء')) ?></button><button type="button" class="d" id="ryes"><?= e(t('حذف غير المحفوظ')) ?></button><button type="button" class="d" id="fyes" hidden><?= e(t('حفظ نسختي')) ?></button></div></dialog>
<dialog id="ndlg" aria-labelledby="nq"><p id="nq"><?= e(t('حفظ زميل نسخة أحدث، ولديك على هذا الجهاز مسودة غير محفوظة. أيهما تفتح؟')) ?></p><div><button type="button" id="nmine"><?= e(t('مسودتي')) ?></button><button type="button" id="ntheirs"><?= e(t('نسخة زميلي (تُحذف مسودتي)')) ?></button></div></dialog>
<script<?= csp_nz() ?>>
(function () {
  var C = <?= json_encode(['rev' => (int)($S['rev'] ?? 0), 'okS' => t('حُفظ المستند مع الصفقة ✓'), 'unS' => t('تعديلات غير محفوظة'), 'conf' => t('حفظ زميل نسخة أحدث من هذا المستند. هل تحفظ نسختك فوقها؟'), 'q0' => t('هل تريد حذف تعديلاتك غير المحفوظة والعودة إلى آخر نسخة محفوظة؟'), 'noD' => t('اكتب وصف كل بند له سعر.'), 'val' => $val, 'names' => ['from' => t('بيانات الشركة'), 'no' => t('رقم المستند'), 'date' => t('التاريخ'), 'valid' => t('صالح حتى'), 'to' => t('اسم العميل'), 'to2' => t('بيانات العميل'), 'about' => t('بخصوص'), 'ft' => t('ملاحظات المستند')], 'csrf' => csrf_token(), 'save' => $canSave, 'k' => 'crmdoc-' . $wid . '-' . (int)($_SESSION['uid'] ?? current_user()['id'] ?? 0) . '-' . (int)$d['id'], 't' => $isInv ? 'i' : 'q', 'saved' => t('حُفظ ✓'), 'err' => t('تعذّر الحفظ. حاول مرة أخرى.'), 'bad' => t('راجع الأرقام المظللة: الكمية والسعر والضريبة أرقام موجبة فقط.')], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
  var $ = function (i) { return document.getElementById(i); }, tb = document.querySelector('#items tbody'), tax = $('tax'), cur = $('cur'), disc = $('disc'), dy = $('dy'), msg = $('msg'), mt, tpl = tb.rows[0].cloneNode(true);
  tpl.cells[0].textContent = ''; tpl.querySelector('[data-q]').textContent = '1'; tpl.querySelector('[data-p]').textContent = '0';
  function wipe() { try { ['-rows', '-i', '-q', '-m', '-rev', '-pick'].forEach(function (k) { localStorage.removeItem(C.k + k); }); } catch (e) {} }
  document.querySelectorAll('[data-k]').forEach(function (x) { x.setAttribute('role', 'textbox'); x.setAttribute('aria-label', C.names[x.dataset.k]); });
  $('more').onclick = function () { var o = document.querySelector('.bar').classList.toggle('open'); this.setAttribute('aria-expanded', o); };
  function say(m) { msg.textContent = m; clearTimeout(mt); mt = setTimeout(function () { msg.textContent = ''; }, 5000); }
  // أرقام عربية، «٫» عشرية، وفواصل آلاف. غير الصحيح = null ويُظلَّل بدل أن يُحسب خطأً
  function n(v) { v = String(v).replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }).replace(/٫/g, '.').replace(/[٬،]/g, ',').replace(/\s/g, ''); if (v === '') return 0;
    if (/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(v)) v = v.replace(/,/g, ''); else if (/^\d+,\d{1,3}$/.test(v)) v = v.replace(',', '.'); return /^(\d+\.?\d*|\.\d+)$/.test(v) ? parseFloat(v) : null; }
  function dp() { return /^(KWD|BHD|OMR|JOD|TND|LYD|IQD|د\.?ك|د\.?ب|ر\.?ع)/i.test(cur.value.trim()) ? 3 : 2; } // عملات بثلاث خانات عشرية
  function rd(x) { x = +x || 0; var a = +Math.abs(x).toPrecision(15), d = dp(); if (!(a < 1e15) || a < 1e-6) return a < 1e-6 ? 0 : x; return (x < 0 ? -1 : 1) * (+(Math.round(+(a + 'e' + d)) + 'e-' + d) || 0); } /* التقريب نفسه في رابط العرض والخادم */
  function f(x) { return '\u2066' + x.toLocaleString('en-US', { minimumFractionDigits: dp(), maximumFractionDigits: dp() }) + (cur.value.trim() ? '\u00a0' + cur.value.trim() : '') + '\u2069'; }
  var ok = true;
  function mark(el, bad) { el.style.boxShadow = bad ? 'inset 0 0 0 2px #dc2626' : ''; el.setAttribute('aria-invalid', bad ? 'true' : 'false'); if (bad) ok = false; }
  function dsc(s) { var v = n(disc.value), p = dy.value === 'p', b = v === null || (p && v > 100); mark(disc, b); if (b || !v || s <= 0) return 0; return p ? rd(+(s * v / 100).toPrecision(15)) : Math.min(s, rd(v)); }
  function calc() { ok = true; var s = 0; [].forEach.call(tb.rows, function (r) { var q = r.querySelector('[data-q]'), p = r.querySelector('[data-p]'), a = n(q.textContent), b = n(p.textContent); mark(q, a === null); mark(p, b === null);
      var t = rd((a || 0) * (b || 0)); r.querySelector('[data-t]').textContent = f(t); s = rd(s + t); r.querySelector('.x').hidden = tb.rows.length < 2; }); // المجموع = جمع السطور المعروضة
    var tp = n(tax.value), bad = tp === null || tp > 100; mark(tax, bad); tp = bad ? 0 : tp; var d0 = dsc(s), net = rd(s - d0), tv = rd(+(net * tp / 100).toPrecision(15)); $('drow').hidden = !d0; $('dval').textContent = f(-d0); $('dp').textContent = dy.value === 'p' && d0 ? ' (' + n(disc.value) + '%)' : ''; $('sub').textContent = f(s); $('taxp').textContent = tp; $('taxv').textContent = f(tv); $('grand').textContent = f(rd(net + tv)); }
  // المسودة على هذا الجهاز: البنود مشتركة بين العرض والفاتورة، والنصوص لكل مستند
  function get(k) { try { return JSON.parse(localStorage.getItem(C.k + k) || 'null'); } catch (e) { return null; } }
  function put(k, v) { try { localStorage.setItem(C.k + k, JSON.stringify(v)); $('reset').hidden = false; } catch (e) {} }
  function keep() { put('-rows', [].map.call(tb.rows, function (r) { return [r.cells[0].innerText, r.cells[1].textContent, r.cells[2].textContent]; }));
    var o = {}; document.querySelectorAll('[data-k]').forEach(function (x) { o[x.dataset.k] = x.innerText; }); put('-' + C.t, o); put('-m', { tax: tax.value, cur: cur.value, disc: disc.value, dy: dy.value }); put('-rev', C.rev); $('st').textContent = C.unS; dirty = true; }
  var dirty = false, had = get('-rows') || get('-i') || get('-q') || get('-m'); if (had && (get('-rev') || 0) !== C.rev) { had = 'old'; } // مسودة على نسخة أقدم من المحفوظة: تبقى، والعضو يختار
  var rows = get('-rows'), txt = get('-' + C.t), mny = get('-m'); if (had === 'old') { if (!rows && !txt && !mny) put('-rev', C.rev); else if (get('-pick') === C.rev) { put('-rev', C.rev); } else { rows = txt = mny = null; $('ndlg').showModal(); } }
  $('ntheirs').addEventListener('click', function () { wipe(); $('ndlg').close(); }); $('nmine').addEventListener('click', function () { put('-pick', C.rev); dirty = false; location.reload(); }); $('ndlg').addEventListener('cancel', function (e) { e.preventDefault(); }); if (rows || txt || mny) { dirty = true; $('st').textContent = C.unS; }
  if (rows && rows.length) { tb.innerHTML = ''; rows.forEach(function (x) { var r = tpl.cloneNode(true); for (var i = 0; i < 3; i++) r.cells[i].textContent = x[i]; tb.appendChild(r); }); }
  if (txt) document.querySelectorAll('[data-k]').forEach(function (x) { if (txt[x.dataset.k] != null) x.innerText = txt[x.dataset.k]; });
  if (mny) { tax.value = mny.tax; cur.value = mny.cur; if (mny.disc != null) { disc.value = mny.disc; dy.value = mny.dy; } }
  $('reset').hidden = !(rows || txt || mny);
  $('reset').addEventListener('click', function () { $('rdlg').showModal(); $('rno').focus(); }); $('rno').addEventListener('click', function () { $('rdlg').close(); });
  $('ryes').addEventListener('click', function () { wipe(); dirty = false; location.reload(); });
  document.querySelector('.sheet').addEventListener('input', function () { calc(); keep(); });
  tax.addEventListener('input', calc); cur.addEventListener('input', calc); [disc, dy].forEach(function (x) { x.addEventListener('input', calc); x.addEventListener('change', keep); });
  if ($('upd')) $('upd').onclick = function () { var r = tb.rows[0], q = n(r.querySelector('[data-q]').textContent) || 1, p = r.querySelector('[data-p]'); p.textContent = +(C.val / q).toFixed(6); disc.value = ''; nice(p); calc(); keep(); document.querySelector('.stale').remove(); };
  document.addEventListener('paste', function (e) { var x = e.target.closest && e.target.closest('[contenteditable]'); if (!x) return; e.preventDefault(); document.execCommand('insertText', false, (e.clipboardData.getData('text/plain') || '').replace(x.matches('td,span') ? /\s*\n\s*/g : /\r/g, x.matches('td,span') ? ' ' : '')); }); // نص فقط: اللصق المنسّق كان يكسر الورقة
  document.addEventListener('drop', function (e) { if (e.target.closest && e.target.closest('[contenteditable]')) e.preventDefault(); });
  function nice(c) { var v = n(c.textContent); if (v !== null) c.textContent = c.matches('[data-p]') ? v.toLocaleString('en-US', { minimumFractionDigits: v % 1 ? dp() : 0, maximumFractionDigits: 6 }) : v.toLocaleString('en-US', { maximumFractionDigits: 6 }); }
  tb.addEventListener('focusout', function (e) { if (e.target.matches('[data-q],[data-p]')) nice(e.target); }); tb.querySelectorAll('[data-q],[data-p]').forEach(nice);
  tb.addEventListener('keydown', function (e) { if (e.key !== 'Enter' || !e.target.matches('[data-q],[data-p]')) return; e.preventDefault(); $('add').click(); });
  tb.addEventListener('click', function (e) { if (!e.target.closest('.x') || tb.rows.length < 2) return; e.target.closest('tr').remove(); calc(); keep(); $('add').focus(); });
  $('add').addEventListener('click', function () { var r = tpl.cloneNode(true); tb.appendChild(r); r.cells[0].focus(); calc(); keep(); });
  $('print').addEventListener('click', function () { calc(); if (!ok) return say(C.bad); window.print(); });
  function save() { calc(); if (tax.getAttribute('aria-invalid') === 'true') return say(C.bad);
    var fd = new FormData(); fd.append('tax', tax.value); fd.append('cur', cur.value.trim()); fd.append('_csrf', C.csrf); fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).then(function (j) { say(j.ok ? C.saved : j.error || C.err); }).catch(function () { say(C.err); }); }
  tax.addEventListener('change', keep); cur.addEventListener('change', keep); if (C.save) $('defs').addEventListener('click', save);
  function store(force) { calc(); if (!ok) return say(C.bad); var nb = [].filter.call(tb.rows, function (r) { return !r.cells[0].innerText.trim() && n(r.cells[2].textContent) > 0; })[0]; if (nb) { nb.cells[0].focus(); return say(C.noD); } var b = $('save'), o = {}; document.querySelectorAll('[data-k]').forEach(function (x) { o[x.dataset.k] = x.innerText; });
    var fd = new FormData(), sent; fd.append('_csrf', C.csrf); fd.append('doc', sent = JSON.stringify({ rev: C.rev, force: force ? 1 : 0, tax: n(tax.value), disc: n(disc.value) ? [dy.value, n(disc.value)] : null, cur: cur.value.trim(), txt: o, rows: [].map.call(tb.rows, function (r) { return [r.cells[0].innerText, n(r.cells[1].textContent), n(r.cells[2].textContent)]; }) })); b.disabled = true;
    fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).then(function (j) { b.disabled = false;
      if (j.conflict) { $('rq').textContent = C.conf; $('ryes').hidden = true; $('fyes').hidden = false; $('rdlg').showModal(); return; } if (!j.ok) return say(j.error || C.err); C.rev = j.rev; try { ['-rows', '-' + C.t, '-m'].forEach(function (k) { localStorage.removeItem(C.k + k); }); } catch (e) {} if (get(C.t === 'q' ? '-i' : '-q')) put('-rev', C.rev); dirty = false; /* مسودة المستند الآخر تبقى */ $('reset').hidden = true; $('st').textContent = C.okS; say(j.note || C.saved); if (tb.rows.length > 1) [].slice.call(tb.rows).forEach(function (r) { if (!r.cells[0].innerText.trim() && tb.rows.length > 1) r.remove(); }); calc(); }).catch(function () { b.disabled = false; say(C.err); }); }
  $('save').addEventListener('click', function () { store(false); }); $('fyes').addEventListener('click', function () { $('rdlg').close(); store(true); });
  $('rdlg').addEventListener('close', function () { $('rq').textContent = C.q0; $('ryes').hidden = false; $('fyes').hidden = true; });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  calc();
})();
</script>
</body></html>
<?php exit;
