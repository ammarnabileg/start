<?php
/** تقرير الحملات: معاينة وطباعة، وإنشاء رابط قراءة فقط للعميل */
$err = null; $z = zernio_or_null($err); $range = is_string($_GET['r'] ?? null) && ads_range_ok($_GET['r']) ? $_GET['r'] : '30';
$raw = is_string($_GET['ids'] ?? null) ? $_GET['ids'] : ''; $ids = []; foreach (array_slice(explode(',', $raw), 0, 50) as $x) { $p = explode('|', trim($x), 2); if ($p[0] !== '' && isset($p[1]) && in_array($p[1], ads_campaign_platforms(), true)) $ids[] = [mb_substr($p[0], 0, 80), $p[1]]; }
$canLink = (can('ads.spend') || can('team.manage')) && adr_creator_ok((int)(current_user()['id'] ?? 0));
$bad = $raw !== '' && !$ids; // معرّفات غير صحيحة لا تتحول إلى «كل الحملات»
$ttl = mb_substr(trim(is_string($_POST['title'] ?? null) ? $_POST['title'] : ''), 0, 120) ?: t('تقرير الحملات الإعلانية');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf(); $o = ['ok' => false, 'msg' => t('طلب غير صحيح.')];
    try {
        if (!$canLink) $o['msg'] = t('مالكش صلاحية.');
        elseif (($_POST['action'] ?? '') === 'revoke') { $ok = adr_revoke((int)($_POST['id'] ?? 0)); $o = ['ok' => $ok, 'msg' => $ok ? t('أُلغي الرابط، ولم يعد يفتح.') : t('هذا الرابط غير موجود أو أُلغي من قبل.'), 'links' => adr_links()]; }
        elseif (($_POST['action'] ?? '') === 'link' && $z && !$bad) $o = ['ok' => true, 'url' => adr_create($z, $ids, ($_POST['fix'] ?? '') === '1' ? implode('_', ads_date_range($range)) : $range, $ttl, (int)($_POST['days'] ?? 30), ($_POST['spend'] ?? '') === '1'), 'links' => adr_links(), 'msg' => t('أُنشئ الرابط. انسخه الآن، فلن يظهر مرة أخرى.')];
    } catch (Exception $e) { $o['msg'] = ads_err($e); }
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($o, JSON_UNESCAPED_UNICODE); exit;
}
$snap = null;
if ($z && !$bad) try { $al = ads_allowed_ids($z); $snap = adr_build($z, $ids, $range, true, $al === null ? null : function ($a) use ($al) { return in_array($a, $al, true); }); } catch (Exception $e) { $err = ads_err($e); }
elseif ($bad) $err = t('لم نتعرف على الحملات المطلوبة. ارجع إلى قائمة الحملات واخترها من جديد.');

render(t('تقرير الحملات'), 'ads', function () use ($snap, $err, $ttl, $range, $ids, $raw, $canLink) { ?>
  <div class="flex flex-wrap items-center gap-2 mb-4">
    <a class="btn-ghost me-auto" href="<?= e(url('ad_builder', ['r' => $range])) ?>"><?= e(t('كل الحملات')) ?></a>
    <form method="get"><input type="hidden" name="p" value="ad_report"><?php if ($raw !== ''): ?><input type="hidden" name="ids" value="<?= e($raw) ?>"><?php endif; ?><select class="input !w-auto" name="r" aria-label="<?= e(t('الفترة')) ?>" onchange="this.form.submit()"><?php foreach (ads_date_presets() + (ads_custom_range($range) ? [$range => implode(' - ', ads_custom_range($range))] : []) as $k => $l): ?><option value="<?= e((string)$k) ?>" <?= (string)$k === $range ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></form>
    <?php if ($snap && $snap['rows']): ?><button type="button" class="btn-ghost" onclick="window.print()"><?= ui_icon('download', 'w-4 h-4') ?><?= e(t('طباعة أو حفظ PDF')) ?></button><?php if ($canLink): ?><button type="button" class="btn-primary" id="adl-open"><?= ui_icon('link', 'w-4 h-4') ?><?= e(t('رابط للعميل')) ?></button><?php endif; endif; ?>
  </div>
  <?php if ($snap) echo adr_html($snap, $ttl, (string)ws('name'), adr_logo((int)ws('id'))); else echo '<div class="card">' . ui_empty(t('تعذّر إعداد التقرير'), (string)$err, 'megaphone') . '</div>'; ?>
  <?php if ($canLink): ?>
  <dialog id="adl" class="card p-0 w-[34rem] max-w-[calc(100vw-2rem)]" aria-labelledby="adl-h"><div class="p-5">
    <div class="flex items-center gap-2 mb-3"><h2 id="adl-h" class="font-bold text-ink-900 me-auto"><?= e(t('رابط للعميل')) ?></h2><button type="button" class="btn-ghost !p-2" data-x aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button></div>
    <p class="text-sm text-ink-600 mb-4"><?= e(t('من يفتح الرابط يرى هذا التقرير فقط، بلا تسجيل دخول. لا تظهر له الملاحظات ولا المهام ولا أسماء الفريق.')) ?></p>
    <form id="adl-f" class="grid gap-4"><label class="block"><span class="label"><?= e(t('عنوان التقرير')) ?></span><input class="input" name="title" maxlength="120" value="<?= e($ttl) ?>"></label>
      <label class="block"><span class="label"><?= e(t('مدة الرابط')) ?></span><select class="input" name="days"><?php foreach ([7, 30, 90] as $d): ?><option value="<?= $d ?>" <?= $d === 30 ? 'selected' : '' ?>><?= e(t('%s يومًا', (string)$d)) ?></option><?php endforeach; ?></select></label>
      <label class="flex items-center gap-2 text-sm text-ink-800 min-h-[32px]"><input type="checkbox" name="spend" value="1"><span><?= e(t('اعرض الإنفاق وتكلفة النتيجة للعميل')) ?></span></label>
      <?php if (!ads_custom_range($range)): ?><label class="flex items-center gap-2 text-sm text-ink-800 min-h-[32px]"><input type="checkbox" name="fix" value="1"><span><?= e(t('ثبّت الفترة على %s. من دون ذلك تتقدم الفترة مع كل تحديث', implode(' - ', array_map(function ($x) { return date('d/m/Y', strtotime($x)); }, ads_date_range($range))))) ?></span></label><?php endif; ?>
      <button class="btn-primary justify-center"><?= e(t('أنشئ الرابط')) ?></button></form>
    <div id="adl-u" hidden class="grid gap-2 mt-4 rounded-xl bg-brand-50 p-3"><p class="text-sm text-brand-800"><?= e(t('انسخ الرابط الآن، فلن يظهر مرة أخرى.')) ?></p><div class="flex gap-2"><input class="input" readonly dir="ltr" aria-label="<?= e(t('رابط التقرير')) ?>"><button type="button" class="btn-primary" id="adl-c"><?= e(t('نسخ')) ?></button></div></div>
    <h3 class="font-semibold text-ink-900 mt-5 mb-2"><?= e(t('الروابط السارية')) ?></h3><ul id="adl-l" class="grid gap-1 text-sm max-h-60 overflow-auto"></ul>
  </div></dialog>
  <script>window.ADL = <?= json_encode(['csrf' => csrf_token(), 'url' => url('ad_report', array_filter(['ids' => $raw, 'r' => $range], 'strlen')), 'l' => adr_links(), 'T' => ['none' => t('لا روابط سارية.'), 'off' => t('إلغاء الرابط'), 'q' => t('إلغاء رابط «%s»؟ لن يفتح لأي شخص بعد ذلك.'), 'until' => t('حتى %s'), 'views' => t('فُتح %s مرة'), 'blk' => t('متوقف: لم يعد لمنشئه وصول إلى الحملات'), 'spend' => t('يعرض الإنفاق'), 'copied' => t('نُسخ الرابط.'), 'err' => t('تعذّر الاتصال. حاول مرة أخرى.')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script><script src="assets/ad-report.js?v=<?= asset_v('assets/ad-report.js') ?>"></script>
  <?php endif;
}, []);
