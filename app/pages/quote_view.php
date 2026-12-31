<?php
/** صفحة عامة: عرض السعر التفاعلي للعميل من رابط سري. تعرض النسخة المحفوظة فقط */
$tok = in_str($_GET, 't', 80); $post = $_SERVER['REQUEST_METHOD'] === 'POST';
header('X-Robots-Tag: noindex, nofollow, noarchive'); header('Referrer-Policy: no-referrer'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
$J = function (array $a, int $c = 200) { while (ob_get_level() > 0) @ob_end_clean(); http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($a, JSON_UNESCAPED_UNICODE)); };
$stop = function (int $c, string $m) use ($post, $J) { if ($post) $J(['ok' => false, 'error' => $m], $c); media_msg_page($c, $m); };
if (throttle_count('qvl', client_ip(), 15) >= 30) { header('Retry-After: 900'); $stop(429, t('محاولات كثيرة. حاول بعد 15 دقيقة.')); }
$l = ql_public($tok); if (!$l) { throttle_hit('qvl', client_ip()); $stop(404, t('هذا الرابط غير موجود أو أوقفه من أرسله. اطلب رابطًا جديدًا.')); }
$s = json_decode((string)$l['data'], true); if (!isset($_COOKIE['lang'])) $_COOKIE['lang'] = ($s['lang'] ?? 'ar') === 'en' ? 'en' : 'ar'; // لغة العرض ما لم يختر الزائر لغة
pref_here('quote_view', ['t' => $tok]); $wid = (int)$l['workspace_id'];
$wq = db()->prepare('SELECT status FROM workspaces WHERE id = ?'); $wq->execute([$wid]);
if (!is_array($s) || ws_closed($wid) || ((string)$wq->fetchColumn() ?: 'active') !== 'active' || !ai_as_workspace($wid, function () { return module_enabled('crm'); })) $stop(410, t('هذا الرابط لم يعد متاحًا. اطلب رابطًا جديدًا ممن أرسله.'));
$exp = (int)$l['exp'] < time(); $acc = (bool)$l['accepted_at']; $prev = ql_member($wid);
if ((int)$l['hold'] && !$prev && !$acc) { $m = t('يُراجع %s هذا العرض الآن. افتح الرابط لاحقًا أو تواصل معه.', (string)$s['co']); $post ? $stop(410, $m) : ql_closed(410, $m, $s); }
if ($exp && !$acc) {
    if ($post && !$prev && in_str($_POST, 'a', 10) === 'renew') { try { ql_renew($l); } catch (Throwable $e) { error_log('quote renew: ' . $e->getMessage()); ql_closed(500, t('تعذّر الإرسال. حاول مرة أخرى.'), $s, $tok); } ql_closed(200, t('وصل طلبك إلى %s. يعمل الرابط نفسه بعد التجديد.', (string)$s['by'] ?: (string)$s['co']), $s, '', true); }
    $m = t('انتهت صلاحية هذا العرض. تواصل مع %s لتجديده.', (string)$s['by'] ?: (string)$s['co']); $post ? $stop(410, $m) : ql_closed(410, $m, $s, $prev ? '' : $tok);
}
if ($post) {
    $a = in_str($_POST, 'a', 10); if ($prev) $J($a === 'beat' ? ['ok' => true, 'rev' => (int)$l['rev']] : ['ok' => false, 'error' => t('هذه معاينة. الموافقة والأسئلة للعميل فقط.')]);
    try {
        if ($a === 'beat') { ql_beat($l, $_POST); $J(['ok' => true, 'rev' => (int)$l['rev']]); }
        if ($acc && $a !== 'ask') throw new RuntimeException(t('تمت الموافقة على هذا العرض من قبل.'));
        if ($a === 'ok') { ql_accept($l, $_POST); $J(['ok' => true, 'm' => t('شكرًا لك. وصلت موافقتك إلى %s، وسيتواصل معك.', (string)$s['by'] ?: (string)$s['co'])]); }
        if ($a === 'no') { ql_decline($l, $_POST); $J(['ok' => true, 'm' => t('شكرًا لإخبارنا. وصل ردك إلى %s، ويبقى العرض متاحًا حتى نهاية صلاحيته.', (string)$s['by'] ?: (string)$s['co'])]); }
        if ($a === 'ask') { ql_ask($l, $_POST); $J(['ok' => true, 'm' => t('وصل سؤالك إلى %s.', (string)$s['by'] ?: (string)$s['co'])]); }
        $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 422);
    } catch (PDOException $e) { error_log('quote_view: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّر الإرسال. حاول مرة أخرى.')], 500); } catch (RuntimeException $e) { $J(['ok' => false, 'error' => $e->getMessage()]); }
}
$c = ql_calc($s, $acc ? (json_decode((string)$l['pick'], true) ?: null) : null); $dp = ql_dp($s['cur']); $z = new DateTimeZone((string)$s['tz']); $dt = function (int $ts) use ($z) { return (new DateTime('@' . $ts))->setTimezone($z)->format('d/m/Y'); };
$opt = false; foreach ($s['items'] as $x) if ($x['m'] !== 'req' || $x['max']) $opt = true; $ic = function (string $p) { return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $p . '"/></svg>'; };
$lh = $s['logo'] !== '' ? ' ' . e((string)preg_replace('~^(https://[^/]+).*$~i', '$1', $s['logo'])) : '';
header("Content-Security-Policy: default-src 'none'; img-src 'self' data:" . preg_replace('/[^a-z0-9.:\/ -]/i', '', $lh) . "; font-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
$other = lang() === 'ar' ? 'en' : 'ar'; $num = function ($v) { return rtrim(rtrim(number_format((float)$v, 3, '.', ''), '0'), '.'); };
$unit = function (float $v) use ($s, $dp) { return abs(round($v, $dp) - $v) < 1e-9 ? ql_money($v, $s['cur']) : trim(rtrim(rtrim(number_format($v, 6), '0'), '.') . ' ' . $s['cur']); }; // سعر الوحدة كما هو، وإلا بدا الحساب خاطئًا
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?= e($s['title'] . ' · ' . $s['co']) ?></title><meta name="color-scheme" content="light dark">
<meta property="og:type" content="website"><meta property="og:title" content="<?= e($s['title']) ?>"><meta property="og:site_name" content="<?= e($s['co']) ?>"><meta property="og:description" content="<?= e(t('عرض سعر من %s', $s['co'])) ?>">
<link rel="stylesheet" href="<?= e(base_url() . '/assets/quote-view.css?v=' . asset_v('assets/quote-view.css')) ?>"></head>
<body style="--g:<?= e($s['col']) ?>;--gi:<?= e(pub_ink($s['col'])) ?>">
<?php if ($prev): ?><p class="pv"><?= e(t('معاينة: هكذا يرى العميل العرض. زيارتك لا تُسجَّل.')) ?></p><?php endif; ?>
<div class="upd" id="upd" role="status" hidden><span><?= e(t('حُدّث هذا العرض بعد أن فتحته.')) ?></span><button type="button" id="updb"><?= e(t('اعرض النسخة الجديدة')) ?></button></div>
<main class="pg">
  <header class="top"><?php if ($s['logo'] !== ''): ?><img class="li" src="<?= e($s['logo']) ?>" alt=""><?php else: ?><span class="lg" aria-hidden="true"><?= e(mb_substr($s['co'], 0, 1)) ?></span><?php endif; ?><div><b dir="auto"><?= e($s['co']) ?></b><?php if ($s['by'] !== ''): ?><span><?= t('أعدّه %s', '<bdi>' . e($s['by']) . '</bdi>') ?></span><?php endif; ?></div><div class="no"><b dir="auto"><?= e($s['no']) ?></b><span><?= e($dt((int)$s['date'])) ?></span></div><a class="lang" href="<?= e(clean_url(url('quote_view', ['t' => $tok, 'lang' => $other]))) ?>" lang="<?= $other ?>"><?= $other === 'ar' ? 'العربية' : 'English' ?></a></header>
  <section data-s="intro"><h1 dir="auto"><?= e($s['title']) ?></h1><?php if ($s['intro'] !== ''): ?><p class="lead" dir="auto"><?= nl2br(e($s['intro'])) ?></p><?php endif; ?></section>
  <div class="cols"><div>
    <section data-s="items"><h2><?= e(t('ما يشمله العرض')) ?></h2><?php if ($opt && !$acc): ?><p class="hint"><?= e(t('اختر البنود الاختيارية وعدّل الكميات المتاحة، ويتغير الإجمالي مباشرة.')) ?></p><?php endif; ?><div class="card" id="items"><?php foreach ($s['items'] as $i => $x): $on = in_array($i, $c['on'], true); $q = $c['q'][$i]; ?>
      <div class="it<?= $on ? '' : ' off' ?>" data-i="<?= $i ?>"><?php if ($x['m'] !== 'req'): ?><input type="checkbox" class="tg" aria-label="<?= e(t('إضافة %s', $x['t'])) ?>"<?= $on ? ' checked' : '' ?><?= $acc ? ' disabled' : '' ?>><?php else: ?><span class="inc"><?= $ic('M5 13l4 4L19 7') ?></span><?php endif; ?><b dir="auto"><?= nl2br(e($x['t'])) ?></b><span class="pr"><bdi><?= e(ql_money(round($q * $x['p'], $dp), $s['cur'])) ?></bdi></span>
        <p><?php if ($x['d'] !== ''): ?><span dir="auto"><?= e($x['d']) ?></span><?php endif; ?><em><?= e($x['m'] !== 'req' ? t('اختياري') : t('ضمن العرض')) ?></em><?php if ((float)$q !== 1.0 || $x['max']): ?><small><bdi class="u"><?= e($num($q)) ?></bdi> × <bdi><?= e($unit((float)$x['p'])) ?></bdi></small><?php endif; ?></p>
        <?php if ($x['max'] && !$acc): ?><div class="qty" role="group" aria-label="<?= e(t('كمية %s', $x['t'])) ?>"><button type="button" data-q="-1" aria-label="<?= e(t('تقليل الكمية')) ?>">−</button><output><?= e($num($q)) ?></output><button type="button" data-q="1" aria-label="<?= e(t('زيادة الكمية')) ?>">+</button></div><?php endif; ?></div><?php endforeach; ?></div></section>
    <?php if ($s['steps']): $n = count($s['steps']); ?><section data-s="steps"><h2><?= e(t('مراحل التنفيذ')) ?></h2><ol class="card steps"><?php foreach ($s['steps'] as $i => $x): ?><li><i style="--w:<?= round(($i + 1) / $n * 100) ?>%"></i><b dir="auto"><?= e($x[0]) ?></b><span dir="auto"><?= nl2br(e($x[1])) ?></span></li><?php endforeach; ?></ol></section><?php endif; ?>
    <?php if ($s['faq']): ?><section data-s="faq"><h2><?= e(t('قبل أن توافق')) ?></h2><div class="card"><?php foreach ($s['faq'] as $x): ?><details><summary dir="auto"><?= e($x[0]) ?></summary><p dir="auto"><?= nl2br(e($x[1])) ?></p></details><?php endforeach; ?></div></section><?php endif; ?>
    <?php if ($s['from'] !== ''): ?><p class="from" dir="auto"><?= nl2br(e($s['from'])) ?></p><?php endif; ?>
  </div>
  <aside data-s="sum"><div class="card sum"><h2><?= e(t('ملخص العرض')) ?></h2><dl><dt><?= e(t('المجموع')) ?></dt><dd><bdi id="s1"><?= e(ql_money($c['sub'], $s['cur'])) ?></bdi></dd><?php if (!empty($s['disc'])): ?><dt><?= e($s['disc'][0] === 'p' ? t('الخصم %s%%', $num($s['disc'][1])) : t('الخصم')) ?></dt><dd><bdi id="s5"><?= e(ql_money(-$c['disc'], $s['cur'])) ?></bdi></dd><?php endif; ?><?php if ($s['tax'] > 0): ?><dt><?= e(t('الضريبة %s%%', $num($s['tax']))) ?></dt><dd><bdi id="s2"><?= e(ql_money($c['tax'], $s['cur'])) ?></bdi></dd><?php endif; ?></dl><p class="big" aria-live="polite"><bdi id="s3"><?= e(ql_money($c['total'], $s['cur'])) ?></bdi></p>
    <?php if (!$acc): ?><p class="val"><?= e(t('العرض صالح حتى %s', $dt((int)$l['exp']))) ?></p>
    <div id="act"><button type="button" class="pb" id="acc"><?= e(t('الموافقة على العرض')) ?></button><button type="button" class="gb" id="ask"><?= e(t('لدي سؤال')) ?></button><button type="button" class="gb" data-print><?= e(t('طباعة أو حفظ PDF')) ?></button><button type="button" class="tb" id="nob"><?= e(t('غير مناسب الآن')) ?></button></div>
    <form class="sign" id="sg" hidden novalidate><label><?= e(t('اسمك الكامل')) ?><input name="name" autocomplete="name" maxlength="120" dir="auto" aria-describedby="er" required></label><div class="sgp"><div><span id="sgl"><?= e(t('توقيعك (اختياري)')) ?></span><button type="button" class="tb" id="sgx" hidden><?= e(t('مسح')) ?></button></div><canvas id="sgs" width="600" height="200" role="img" aria-labelledby="sgl"></canvas></div><p class="mut"><?= e(t('بالتأكيد أنت توافق على البنود والإجمالي الظاهرين أمامك.')) ?></p><button class="pb"><?= e(t('تأكيد الموافقة')) ?></button><button type="button" class="gb" data-b><?= e(t('رجوع')) ?></button></form>
    <form class="sign" id="nf" hidden novalidate><label><?= e(t('ما السبب؟ (اختياري)')) ?><textarea name="why" rows="2" maxlength="500" dir="auto"></textarea></label><button class="pb"><?= e(t('إرسال الرد')) ?></button><button type="button" class="gb" data-b><?= e(t('رجوع')) ?></button></form>
    <?php else: ?><p class="ok"><?= t('وافق %s على هذا العرض في %s.', '<bdi>' . e((string)$l['accepted_name']) . '</bdi>', e(ai_as_workspace($wid, function () use ($l) { return fmt_date((string)$l['accepted_at'], 'd/m/Y'); }))) ?> <?= t('سيتواصل معك %s.', '<bdi>' . e((string)$s['by'] ?: (string)$s['co']) . '</bdi>') ?></p>
    <?php if (($sig = ql_sig_src($l)) !== ''): ?><div class="sgd"><img src="<?= e($sig) ?>" width="600" height="200" alt="<?= e(t('توقيع %s', (string)$l['accepted_name'])) ?>"></div><?php endif; ?>
    <div id="act"><button type="button" class="gb" id="ask"><?= e(t('لدي سؤال')) ?></button><button type="button" class="gb" data-print><?= e(t('طباعة أو حفظ PDF')) ?></button></div><?php endif; ?>
    <form class="sign" id="qf" hidden novalidate><label><?= e(t('سؤالك')) ?><textarea name="q" rows="3" maxlength="1000" dir="auto" aria-describedby="er" required></textarea></label><button class="pb"><?= e(t('إرسال السؤال')) ?></button><button type="button" class="gb" data-b><?= e(t('رجوع')) ?></button></form>
    <p class="er" id="er" role="alert" hidden></p><p class="ok" id="ok" role="status" hidden></p></div>
    <p class="mut c"><?= e(t('يعرف مُعدّ العرض متى تفتحه، ووقت قراءته، والبنود التي تختارها.')) ?></p>
    <a class="by" href="<?= e(clean_url(rtrim(base_url(), '/') . '/' . url('home'))) ?>" target="_blank" rel="noopener"><?= t('صُنع بواسطة %s', '<b>ungiz.com</b>') ?></a></aside></div>
  <?php if (!$acc): ?><div class="mb" id="mb"><div><span><?= e($s['tax'] > 0 ? t('الإجمالي مع الضريبة') : t('الإجمالي')) ?></span><b><bdi id="s4"><?= e(ql_money($c['total'], $s['cur'])) ?></bdi></b></div><button type="button" class="pb" id="acc2"><?= e(t('الموافقة')) ?></button></div><?php endif; ?>
</main>
<script type="application/json" id="qd"><?= json_encode(['k' => substr(hash('sha256', 'pick|' . $tok), 0, 16), 'u' => url('quote_view', ['t' => $tok]), 'rev' => (int)$l['rev'], 'acc' => $acc, 'prev' => $prev, 'tax' => (float)$s['tax'], 'disc' => $s['disc'] ?? null, 'cur' => $s['cur'], 'dp' => $dp, 'it' => array_map(function ($x) { return [$x['q'], $x['p'], $x['m'], $x['max']]; }, $s['items']), 'err' => t('تعذّر الإرسال. حاول مرة أخرى.')], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?></script>
<script src="<?= e(base_url() . '/assets/quote-view.js?v=' . asset_v('assets/quote-view.js')) ?>" defer></script>
</body></html>
<?php exit;
