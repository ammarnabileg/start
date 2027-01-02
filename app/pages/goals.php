<?php
/** الأهداف الشهرية للشركة ومتابعة التقدم */
$wid = (int)ws('id');
$canManage = can('goals.manage');
$metrics = rp_goal_metrics_mine();
$tz = rp_tz($wid);
$now = new DateTime('now', new DateTimeZone($tz));
$thisMonth = $now->format('Y-m');
// نطاق معقول للتصفح: سنتان للخلف وسنة للأمام
$minMonth = (clone $now)->modify('first day of this month')->modify('-24 months')->format('Y-m');
$maxMonth = (clone $now)->modify('first day of this month')->modify('+12 months')->format('Y-m');
$pick = function ($m) use ($thisMonth, $minMonth, $maxMonth) {
    return is_string($m) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) && $m >= $minMonth && $m <= $maxMonth ? $m : $thisMonth;
};
$month = $pick($_GET['m'] ?? '');
$nf = function ($v) { return rtrim(rtrim(number_format((float)$v, 3, '.', ''), '0'), '.'); };
$crmK = rp_goal_crm_keys();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $m = $pick($_POST['month'] ?? '');
    if (!$canManage) {
        flash('error', t('مالكش صلاحية تعدل الأهداف.'));
        redirect(url('goals', ['m' => $m]));
    }
    if ($m < $thisMonth) { // تعديل هدف شهر انتهى يغيّر سجله بأثر رجعي
        flash('error', t('هذا الشهر انتهى، ولا يمكن تعديل أهدافه.'));
        redirect(url('goals', ['m' => $m]));
    }
    if (($_POST['action'] ?? '') === 'copy') { // أهداف هذا الشهر إلى التالي: ما حُدد هناك من قبل يبقى كما هو
        $to = date('Y-m', strtotime($m . '-01 +1 month')); $src = array_intersect_key(rp_goals($wid, $m), $metrics);
        if ($to > $maxMonth || !$src) { flash('error', t('لا توجد أهداف لنسخها.')); redirect(url('goals', ['m' => $m])); }
        $n = 0; $same = []; $q = db()->prepare('INSERT IGNORE INTO report_goals (workspace_id, month, metric, target, updated_at) VALUES (?, ?, ?, ?, NOW())'); foreach ($src as $k => $g) { $q->execute([$wid, $to, $k, $g['target']]); if ($q->rowCount()) $n++; else $same[] = $metrics[$k]['label']; }
        if ($n) log_activity('goals.copy', $m . ' → ' . $to);
        flash($n ? 'success' : 'info', $n ? t('نُسخت الأهداف إلى الشهر التالي: %s', $n) . ($same ? ' ' . t('وبقيت كما هي لأنها محددة من قبل: %s', implode(is_rtl() ? '، ' : ', ', $same)) : '') : t('أهداف الشهر التالي محددة من قبل، ولم يتغيّر شيء.')); redirect(url('goals', ['m' => $to]));
    }
    // نتحقق من كل الخانات أولًا: قيمة خاطئة كانت تحذف الهدف بصمت
    $in = (array)($_POST['target'] ?? []); $new = []; $bad = []; $was0 = is_array($_POST['was'] ?? null) ? $_POST['was'] : [];
    $keep = function () use ($m, $in) { $_SESSION['goals_old'] = ['m' => $m, 'v' => array_map('strval', array_filter($in, 'is_scalar'))]; };
    foreach ($metrics as $k => $mt) {
        if (!array_key_exists($k, $in)) continue; // خانة لم تُعرض لا تُحذف
        $v = strtr(trim(is_string($in[$k] ?? null) ? $in[$k] : ''), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ',', ' ' => '']);
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $v)) $v = str_replace(',', '', $v); // فاصلة الآلاف فقط: «1,5» لا تصبح 15
        if ($v === '') { $new[$k] = null; continue; }
        $dec = ['response' => 1, 'sales' => 3][$k] ?? 0; // 1e3 وما يشبهه مرفوض: يُحفظ ما يراه المستخدم مكتوبًا
        $why = !preg_match('/^\d+(\.\d+)?$/', $v) ? t('اكتب أرقامًا فقط') : ((float)$v <= 0 ? t('أكبر من صفر') : ((float)$v > 1e12 ? t('الرقم أكبر من المسموح') : (preg_match('/\.(\d*[1-9])0*$/', $v, $dm) && strlen($dm[1]) > $dec ? ($dec ? t('خانات عشرية: %s على الأكثر', $dec) : t('عدد صحيح بلا كسور')) : '')));
        if ($why !== '') { $bad[] = $mt['label'] . ' (' . $why . ')'; continue; }
        $new[$k] = (float)$v;
    }
    if ($bad) {
        $keep(); flash('error', t('لم يُحفظ شيء. راجع: %s', implode(is_rtl() ? '، ' : ', ', $bad)));
        redirect(url('goals', ['m' => $m]));
    }
    $log = []; $clash = [];
    $ins = db()->prepare("INSERT INTO report_goals (workspace_id, month, metric, target, updated_at) VALUES (?, ?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE target = VALUES(target), updated_at = NOW()");
    $del = db()->prepare("DELETE FROM report_goals WHERE workspace_id = ? AND month = ? AND metric = ?");
    // نافذة قديمة لا تعيد قيمة غيّرها زميل ولا تحذف هدفًا وضعه: ما لم يُلمس يُترك، وما غيّره الاثنان يُسأل عنه
    if (!ai_lock('goals', $wid, 5)) { $keep(); flash('error', t('تعذّر حفظ الأهداف. أعد المحاولة.')); redirect(url('goals', ['m' => $m])); }
    $old = rp_goals($wid, $m);
    foreach ($new as $k => $v) if (isset($was0[$k]) && is_scalar($was0[$k])) {
        $w = $was0[$k] === '' ? null : (float)$was0[$k]; $cur = isset($old[$k]) ? (float)$old[$k]['target'] : null;
        if ($v === $w) unset($new[$k]); elseif ($cur !== $w && $cur !== $v) $clash[] = $metrics[$k]['label'] . ' (' . ($cur === null ? t('بلا هدف') : $nf($cur)) . ')';
    }
    if ($clash) { ai_unlock('goals', $wid); $keep(); flash('error', t('لم يُحفظ شيء، فقد عدّل زميل هذه الأهداف بعد أن فتحت الصفحة: %s. ما كتبته باقٍ في خاناته، واحفظ مرة أخرى إن أردت استبدالها.', implode(is_rtl() ? '، ' : ', ', $clash))); redirect(url('goals', ['m' => $m])); }
    db()->beginTransaction();
    try {
        foreach ($new as $k => $v) {
            $was = isset($old[$k]) ? (float)$old[$k]['target'] : null;
            if ($v === $was) continue;
            if ($v === null) $del->execute([$wid, $m, $k]); else $ins->execute([$wid, $m, $k, $v]);
            $log[] = $k . ': ' . ($was === null ? '-' : $nf($was)) . ' → ' . ($v === null ? '-' : $nf($v));
        }
        db()->commit(); ai_unlock('goals', $wid);
    } catch (Throwable $e) {
        db()->rollBack(); ai_unlock('goals', $wid); $keep();
        flash('error', t('تعذّر حفظ الأهداف. أعد المحاولة.'));
        redirect(url('goals', ['m' => $m]));
    }
    if ($log) log_activity('goals.update', $m . ' | ' . implode('; ', $log));
    flash('success', $log ? t('حُفظت أهداف الشهر.') : t('لا تغييرات لحفظها.'));
    redirect(url('goals', ['m' => $m]));
}

$goals = array_intersect_key(rp_goals($wid, $month), $metrics); // مقياس غير معروف (أُضيف من أداة خارجية) لا يدخل في العدد
$hid = array_diff_key(rp_goal_metrics(), $metrics) ? count(array_intersect_key(rp_goals($wid, $month), array_diff_key(rp_goal_metrics(), $metrics))) : 0; $hasApi = (bool)rp_clients($wid);
$act = null; $full = isset($_GET['full']); $wait = false; $allHist = ($_GET['hist'] ?? '') === 'all';
$fxd = getenv('UI_FIXTURES'); $fx = $fxd && is_file($fxd . '/goals.json') ? json_decode((string)file_get_contents($fxd . '/goals.json'), true) : null;
if ($fx && $month === $thisMonth) { $hasApi = true; $act = ['values' => $fx['values'] + rp_month_crm($wid, $month), 'errors' => []]; }
elseif ($month <= $thisMonth && $goals) {
    // الصفحة تظهر فورًا بأرقام العملاء وآخر أرقام محفوظة، ثم تطلب أرقام المنصات وحدها (full=1)
    $soc = array_diff_key($goals, $crmK); $wait = $hasApi && $soc && !$full;
    if ($wait) $act = ['values' => rp_month_crm($wid, $month) + ($month === $thisMonth ? (array)(mi_cache_get('goal.' . $wid . '.' . $month, 3 * 86400) ?: []) : []), 'errors' => []];
    else { $sp = sess_pause(); $act = rp_month_actuals($wid, $month, array_keys($goals)); sess_resume($sp); }
}
// شهر سابق تعذّر جلب أرقامه الآن: نستعمل النتيجة المحفوظة
foreach ($goals as $k => $g) if (($act['values'][$k] ?? null) === null && $g['achieved'] !== null && $month < $thisMonth) $act['values'][$k] = (float)$g['achieved'];
// أرقام العملاء محلية فتُحسب الآن دائمًا: صفقة سُجّلت متأخرة أو عميل حُذف يظهر أثره كما في تقارير المبيعات. التجميد للمنصات فقط
$crmNow = function (string $m, array $g) use ($wid) { if (!array_intersect_key($g, rp_goal_crm_keys())) return $g; foreach (rp_month_crm($wid, $m) as $k => $v) if (isset($g[$k]) && $v !== null) $g[$k]['achieved'] = $v; return $g; };
// الشهر اللي قبله: أهدافه ونتيجته - للاقتراحات في الفورم
$pvM = date('Y-m', strtotime($month . '-01 -1 month')); $prevGoals = array_intersect_key(rp_goals($wid, $pvM), $metrics); if ($pvM < $thisMonth) $prevGoals = $crmNow($pvM, $prevGoals);
$oldIn = $_SESSION['goals_old'] ?? null; unset($_SESSION['goals_old']);
$oldIn = is_array($oldIn) && ($oldIn['m'] ?? '') === $month ? $oldIn['v'] : null;

// السجل: آخر 6 شهور قبل الشهر ده اللي فيها أهداف. النتيجة تُحفظ مرة واحدة بعد أن تستقر أرقام المنصات
$history = []; $fetches = 0;
$st = db()->prepare("SELECT DISTINCT month FROM report_goals WHERE workspace_id = ? AND month < ? ORDER BY month DESC" . ($allHist ? '' : ' LIMIT 7'));
$st->execute([$wid, $thisMonth]);
$hMonths = $st->fetchAll(PDO::FETCH_COLUMN);
$moreHist = !$allHist && count($hMonths) > 6;
$upd = db()->prepare("UPDATE report_goals SET achieved = ? WHERE workspace_id = ? AND month = ? AND metric = ? AND achieved IS NULL");
foreach (($allHist ? $hMonths : array_slice($hMonths, 0, 6)) as $hm) {
    $g = $crmNow($hm, array_intersect_key(rp_goals($wid, $hm), $metrics));
    $missing = array_filter(array_diff_key($g, $crmK), function ($r) { return $r['achieved'] === null; });
    $settled = strtotime($now->format('Y-m-d')) >= strtotime($hm . '-01 +1 month') + 3 * 86400;
    if ($missing && $settled && $hasApi && !$full) $wait = true;
    elseif ($missing && $settled && $fetches < 2) { // شهران كحد أقصى في الفتحة الواحدة حتى لا تتأخر الصفحة
        $fetches++;
        if ($hm === $month && $act && empty($act['errors'])) $a = $act; else { $sp = sess_pause(); $a = rp_month_actuals($wid, $hm, array_keys($missing)); sess_resume($sp); }
        foreach ($missing as $k => $r) if (($v = $a['values'][$k] ?? null) !== null) { $upd->execute([$v, $wid, $hm, $k]); $g[$k]['achieved'] = $v; }
    }
    if ($g) $history[$hm] = ['g' => $g, 'settled' => $settled];
}

render(t('الأهداف الشهرية'), 'goals', function () use ($metrics, $goals, $act, $month, $thisMonth, $minMonth, $maxMonth, $now, $history, $moreHist, $canManage, $hasApi, $prevGoals, $oldIn, $nf, $hid, $wait, $allHist, $crmK) {
    $mLabel = function ($m) { $d = new DateTime($m . '-01'); return (function_exists('fmt_date_loc') && is_rtl() ? fmt_date_loc($d, 'F') : $d->format('F')) . ' ' . $d->format('Y'); };
    $daysIn = (int)date('t', strtotime($month . '-01'));
    $day = (int)$now->format('j');
    // الجزء المنقضي بالساعة: احتساب اليوم الجاري كاملًا كان يُظهر الهدف «متأخرًا» كل صباح
    $elapsed = $month === $thisMonth ? ($day - 1 + ((int)$now->format('G') * 60 + (int)$now->format('i')) / 1440) / $daysIn : ($month < $thisMonth ? 1.0 : 0.0);
    if ($month === $thisMonth) $elapsed = max(0.0001, min(0.9999, $elapsed));
    $prevM = date('Y-m', strtotime($month . '-01 -1 month'));
    $nextM = date('Y-m', strtotime($month . '-01 +1 month'));
    $fmtVal = function ($k, $v) { return $v === null ? '-' : ($k === 'response' ? an_duration((float)$v * 60) : ($k === 'sales' ? rtrim(rtrim(number_format((float)$v, 3), '0'), '.') : an_num($v))); };
    $errOf = function ($k) use ($act) { return $act['errors'][$k === 'response' ? 'response' : ($k === 'followers' ? 'followers' : 'daily')] ?? null; };
    $editable = $canManage && $month >= $thisMonth;
    $states = []; $sum = ['hit' => 0, 'ok' => 0, 'late' => 0, 'nodata' => 0];
    foreach ($goals as $k => $g) {
        $v = $act['values'][$k] ?? null;
        $states[$k] = rp_goal_state($metrics[$k]['lower'], (float)$g['target'], $v === null ? null : (float)$v, $elapsed);
        if ($wait && $v === null && !isset($crmK[$k])) $states[$k] = 'load';
        $b = ['hit' => 'hit', 'ok' => 'ok', 'late' => 'late', 'miss' => 'late', 'nodata' => 'nodata'][$states[$k]] ?? null;
        if ($b) $sum[$b]++;
    }
    $names = ['load' => [t('جارٍ التحميل'), 'badge', 'bg-ink-300'], 'soon' => [t('لم يبدأ بعد'), 'badge', 'bg-ink-300'], 'nodata' => [t('لا توجد بيانات'), 'badge', 'bg-ink-300'], 'hit' => [t('تحقّق'), 'badge badge-green', 'bg-lime-500'],
        'ok' => [t('على المسار'), 'badge badge-green', 'bg-brand-600'], 'late' => [t('متأخر'), 'badge bg-red-50 text-red-700', 'bg-amber-500'], 'miss' => [t('لم يتحقق'), 'badge bg-red-50 text-red-700', 'bg-amber-500']];
    ?>
    <div class="glx">
    <nav class="glx-bar" aria-label="<?= e(t('اختيار الشهر')) ?>">
      <?php $gA = function (string $to, string $l, bool $on, bool $fwd): string { $i = '<span style="display:grid' . ($fwd === is_rtl() ? ';transform:rotate(180deg)' : '') . '">' . ui_icon('chevron', 'w-4 h-4') . '</span>'; return $on ? '<a class="btn-ghost" href="' . e(url('goals', ['m' => $to])) . '" aria-label="' . e($l) . '" title="' . e($l) . '">' . $i . '</a>' : '<span class="btn-ghost" aria-disabled="true" style="opacity:.35">' . $i . '</span>'; }; ?>
      <?= $gA($prevM, t('الشهر السابق'), $prevM >= $minMonth, false) ?><h2 class="glx-m"><?= e($mLabel($month)) ?></h2><?= $gA($nextM, t('الشهر التالي'), $nextM <= $maxMonth, true) ?>
      <?php if ($month !== $thisMonth): ?><a class="glx-now" href="<?= e(url('goals')) ?>"><?= e(t('الشهر الحالي')) ?></a>
      <?php else: ?><span class="glx-day"><?= e(t('اليوم %s من %s', $day, $daysIn)) ?><i style="width:<?= (int)round($elapsed * 100) ?>%"></i></span><?php endif; ?>
    </nav>

    <?php if (function_exists('acc_allowed') && acc_allowed() !== null): ?><p class="text-xs text-ink-500 mb-3"><?= e(t('الأهداف وأرقامها على مستوى الشركة كلها، لا على حساباتك وحدها.')) ?></p><?php endif; ?>
    <?php if ($hid): ?><p class="text-xs text-ink-500 mb-3"><?= e(t('أهداف العملاء والصفقات تظهر لمدير العملاء فقط.')) ?></p><?php endif; ?>
    <?php if (!$hasApi): ?><div class="mb-5"><?php no_api_box(); ?></div><?php endif; ?>

    <?php if ($goals && $month <= $thisMonth): ?>
    <div class="ui-kpis" id="gl-kpis">
      <button type="button" class="ui-kpi gl-f" data-f="" aria-pressed="true"><b><?= count($goals) ?></b><span><?= e(t('أهداف الشهر')) ?><?= $sum['nodata'] ? ' · ' . e(t('بلا بيانات: %s', $sum['nodata'])) : '' ?></span></button>
      <button type="button" class="ui-kpi gl-f" data-f="hit" aria-pressed="false"><b class="!text-lime-700"><?= $sum['hit'] ?></b><span><?= e(t('تحقّقت')) ?></span></button>
      <button type="button" class="ui-kpi gl-f" data-f="ok" aria-pressed="false"><b class="!text-brand-700"><?= $sum['ok'] ?></b><span><?= e(t('على المسار')) ?></span></button>
      <button type="button" class="ui-kpi gl-f" data-f="late" aria-pressed="false"><b class="<?= $sum['late'] ? '!text-red-600' : '' ?>"><?= $sum['late'] ?></b><span><?= e($month < $thisMonth ? t('لم تتحقق') : t('متأخرة')) ?></span></button>
    </div>
    <p class="text-sm text-ink-500 mb-3" id="gl-none" hidden><?= e(t('لا أهداف بهذه الحالة في هذا الشهر.')) ?></p>
    <?php endif; ?>
    <?php if ($wait): ?><p class="text-sm text-ink-600 mb-3" id="gl-wait" role="status" data-err="<?= e(t('تعذّر تحديث أرقام المنصات.')) ?>"><span><?= e(t('جارٍ تحديث أرقام المنصات…')) ?></span> <button type="button" class="btn-ghost" hidden><?= e(t('إعادة المحاولة')) ?></button></p><noscript><a class="link" href="<?= e(url('goals', ['m' => $month, 'full' => 1])) ?>"><?= e(t('إعادة المحاولة')) ?></a></noscript><?php endif; ?>
    <div class="grid lg:grid-cols-3 gap-5">
      <div class="lg:col-span-2 space-y-3 glx-cards">
        <?php if (!$goals && !$editable): ?>
          <div class="ds-state"><div class="ds-state-ico"><?= ui_icon('target', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e(t('لا توجد أهداف لهذا الشهر')) ?></div>
            <div class="ds-state-text"><?= e($month < $thisMonth ? t('هذا الشهر انتهى دون أهداف محددة.') : t('يحدد الأهداف من لديه صلاحية إدارة الإعدادات.')) ?></div></div>
        <?php endif; ?>
        <?php foreach ($metrics as $k => $mt): if (!isset($goals[$k])) continue;
            $target = (float)$goals[$k]['target'];
            $val = $act['values'][$k] ?? null;
            $state = $states[$k]; [$stL, $stC, $barC] = $names[$state];
            $err = $val === null ? $errOf($k) : null;
            $pct = $val !== null && $target > 0 ? ($mt['lower'] ? ($val <= $target ? 100 : $target / $val * 100) : max(0, $val / $target * 100)) : 0;
            $open = !$mt['lower'] && $month === $thisMonth && $val !== null;
            ?>
          <article class="card p-5 glx-card" data-k="<?= e($k) ?>" data-b="<?= e($state === 'miss' ? 'late' : $state) ?>">
            <div class="flex items-center gap-3">
              <h3 class="font-semibold text-ink-900"><?= e($mt['label']) ?></h3>
              <span class="<?= e($stC) ?> ms-auto"><?= e($stL) ?></span>
            </div>
            <?php if ($err): ?>
              <p class="text-sm text-ink-500 mt-2"><?= e($err) ?> <?= e(t('الهدف: %s', $fmtVal($k, $target))) ?></p>
            <?php elseif ($state === 'soon' || $state === 'load'): ?>
              <p class="text-sm text-ink-600 mt-2"><?= e($mt['lower'] ? t('الهدف: أقل من %s', $fmtVal($k, $target)) : t('الهدف: %s', $fmtVal($k, $target))) ?></p>
            <?php else: ?>
              <div class="flex flex-wrap items-baseline gap-2 mt-2">
                <span class="text-2xl font-bold text-ink-900 tabular-nums"><bdi><?= e($fmtVal($k, $val)) ?></bdi></span>
                <span class="text-sm text-ink-500"><?= e($mt['lower'] ? t('الهدف: أقل من %s', $fmtVal($k, $target)) : t('الهدف: %s', $fmtVal($k, $target))) ?></span>
                <?php if ($val !== null): ?><span class="text-sm font-semibold text-ink-700 ms-auto tabular-nums" dir="ltr"><?= e(number_format(floor($pct))) ?>%</span><?php endif; ?>
              </div>
              <?php if ($val !== null): ?>
              <div class="relative h-3 rounded-full bg-ink-100 mt-3 overflow-hidden" role="progressbar" aria-label="<?= e($mt['label']) ?>" aria-valuenow="<?= (int)min(100, floor($pct)) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuetext="<?= e($fmtVal($k, $val) . ' / ' . $fmtVal($k, $target) . ' · ' . $stL) ?>">
                <div class="absolute inset-y-0 start-0 rounded-full <?= $barC ?>" style="<?= in_array($state, ['late', 'miss'], true) ? 'background:#f59e0b !important;' : '' ?>width:<?= e(number_format(min(100, $pct), 1, '.', '')) ?>%"></div>
                <?php if ($open): ?><div class="absolute inset-y-0 w-0.5 bg-ink-900/60" style="inset-inline-start:<?= e(number_format($elapsed * 100, 1, '.', '')) ?>%" title="<?= e(t('المفترض أن تصل إلى هنا اليوم')) ?>"></div><?php endif; ?>
              </div>
              <?php endif; ?>
              <?php if (in_array($k, ['impressions', 'engagement', 'posts'], true) && !empty($act['daily'])) echo rpx_goal_line($act['daily'], $month, $target, $k, $mt['label']); ?>
              <?php if ($open && $val < $target): ?>
                <p class="text-xs text-ink-500 mt-2"><?= e(t('المتوقع حتى الآن: %s · تحتاج %s يوميًا في الأيام المتبقية لبلوغ الهدف.', an_num(round($target * $elapsed)), an_num(ceil(($target - $val) / max(1, $daysIn * (1 - $elapsed)))))) ?></p>
              <?php endif; ?>
              <?php if ($open && $val > 0 && $elapsed >= 0.1 && $state !== 'hit'): $proj = $val / $elapsed; $pp = $proj / $target * 100; ?>
                <p class="mt-3 flex items-center gap-2 rounded-xl px-3 py-2 text-xs <?= $pp >= 100 ? 'bg-lime-50 text-lime-800' : ($pp >= 85 ? 'bg-amber-50 text-amber-800' : 'bg-red-50 text-red-800') ?>">
                  <?= ui_icon($pp >= 100 ? 'target' : ($pp >= 85 ? 'clock' : 'alert'), 'w-4 h-4 shrink-0') ?>
                  <span><?= e(t('بهذه الوتيرة ستُنهي الشهر عند %s (%s%% من الهدف).', an_num(round($proj)), number_format(floor($pp)))) ?></span>
                </p>
              <?php endif; ?>
            <?php endif; ?>
            <?php if ($k === 'sales' && can('crm.view')): ?><a class="link text-sm mt-2 sl-tap" href="<?= e(url('crm_reports')) ?>"><?= e(t('أهداف كل موظف في تقارير المبيعات')) ?></a><?php endif; ?>
          </article>
        <?php endforeach; ?>
        <?php if ($editable): ?>
          <?php if ($goals): ?><details class="gl-edit"<?= $oldIn ? ' open' : '' ?>><summary class="btn-ghost cursor-pointer list-none"><?= ui_icon('pencil', 'w-4 h-4') ?> <?= e(t('تعديل أهداف الشهر')) ?></summary><?php endif; ?>
          <form method="post" class="card p-5 space-y-3 glx-form" id="gl-form" data-fx-reload>
            <?= csrf_field() ?>
            <input type="hidden" name="month" value="<?= e($month) ?>">
            <div><h2 class="font-bold text-ink-900"><?= e(t('أهداف شهر %s', $mLabel($month))) ?></h2>
              <?php if (!$goals): ?><p class="text-sm text-ink-500 mt-1"><?= e(t('اكتب رقمًا لمقياس واحد على الأقل، وسنعرض تقدّمك نحوه يومًا بيوم.')) ?></p><?php endif; ?></div>
            <?php if ($prevGoals): ?>
            <div class="flex flex-wrap gap-1.5">
              <button type="button" class="gl-up rounded-full border border-ink-200 px-3 py-1 text-xs hover:border-brand-400 hover:bg-brand-50" data-f="1"><?= e(t('مثل الشهر الماضي')) ?></button>
              <?php foreach ([10, 20] as $up): ?><button type="button" class="gl-up rounded-full border border-ink-200 px-3 py-1 text-xs hover:border-brand-400 hover:bg-brand-50" data-f="<?= 1 + $up / 100 ?>" title="<?= e(t('هدف الشهر الماضي أصعب بنسبة %s%%', $up)) ?>" aria-label="<?= e(t('هدف الشهر الماضي أصعب بنسبة %s%%', $up)) ?>"><bdi dir="ltr">+<?= $up ?>%</bdi></button><?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div class="grid sm:grid-cols-2 gap-x-4 gap-y-3">
            <?php foreach ($metrics as $k => $mt): $pg = $prevGoals[$k] ?? null; ?>
              <input type="hidden" name="was[<?= e($k) ?>]" value="<?= isset($goals[$k]) ? e($nf($goals[$k]['target'])) : '' ?>">
              <label class="block"><span class="label"><?= e($mt['label']) ?></span>
                <input type="text" maxlength="24" autocomplete="off" inputmode="<?= in_array($k, ['response', 'sales'], true) ? 'decimal' : 'numeric' ?>" name="target[<?= e($k) ?>]" class="input gl-in" dir="ltr" data-prev="<?= $pg ? e($nf($pg['target'])) : '' ?>" data-lower="<?= $mt['lower'] ? 1 : 0 ?>" value="<?= e($oldIn[$k] ?? (isset($goals[$k]) ? $nf($goals[$k]['target']) : '')) ?>" placeholder="<?= e(t('بلا هدف')) ?>">
                <?php if ($pg): ?><span class="text-[11px] text-ink-500"><?= e(t('الشهر الماضي: الهدف %s', $fmtVal($k, (float)$pg['target']))) ?><?= $pg['achieved'] !== null ? ' · ' . e(t('المُنجَز %s', $fmtVal($k, (float)$pg['achieved']))) : '' ?></span><?php endif; ?></label>
            <?php endforeach; ?>
            </div>
            <p class="text-xs text-ink-500"><?= e(t('اترك الخانة فارغة إن لم ترد هدفًا لهذا المقياس.')) ?></p>
            <button class="btn-primary"><?= e(t('حفظ الأهداف')) ?></button>
          </form>
          <?php if ($goals): ?></details><?php if ($nextM <= $maxMonth): ?><form method="post" class="mt-2" data-fx-reload><?= csrf_field() ?><input type="hidden" name="action" value="copy"><input type="hidden" name="month" value="<?= e($month) ?>"><button class="btn-ghost"><?= ui_icon('copy', 'w-4 h-4') ?> <?= e(t('انسخ الأهداف إلى %s', $mLabel($nextM))) ?></button></form><?php endif; ?><?php endif; ?>
          <script<?= csp_nz() ?>>
          (function () {
            var form = document.getElementById('gl-form'), ins = form.querySelectorAll('.gl-in'), dirty = false;
            form.querySelectorAll('.gl-up').forEach(function (b) {
              b.onclick = function () {
                var f = +b.dataset.f;
                ins.forEach(function (i) { // من هدف الشهر الماضي دائمًا: الضغط مرتين لا يضاعف الزيادة
                  var base = +i.dataset.prev; if (!base) return;
                  var low = i.dataset.lower === '1', v = low ? base / f : base * f; v = low ? Math.max(0.1, Math.round(v * 10) / 10) : Math.max(1, Math.round(v));
                  i.value = v; dirty = true;
                });
              };
            });
            form.addEventListener('input', function () { dirty = true; });
            form.addEventListener('submit', function (e) {
              var gone = [].filter.call(ins, function (i) { return i.defaultValue && !i.value; });
              if (gone.length && !e.defaultPrevented && !fxGate(e, <?= json_encode(t('ستُحذف الأهداف التي أفرغتَ خانتها. متابعة؟'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, { danger: true })) return;
              dirty = false;
            });
            addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
          })();
          </script>
        <?php endif; ?>
      </div>

      <div class="space-y-5">
        <section class="card p-5" id="gl-hist">
          <h2 class="font-bold text-ink-900 mb-3"><?= e(t('الشهور السابقة')) ?></h2>
          <?php if (!$history): ?><p class="text-sm text-ink-500"><?= e(t('لا يوجد سجل بعد.')) ?></p><?php endif; ?>
          <?php $ch = []; foreach (array_reverse($history, true) as $hm => $h) foreach ($metrics as $k => $mt) if (isset($h['g'][$k]) && $h['g'][$k]['achieved'] !== null) $ch[$k][] = [$mLabel($hm), (float)$h['g'][$k]['achieved'], (float)$h['g'][$k]['target'], $fmtVal($k, (float)$h['g'][$k]['achieved']), $fmtVal($k, (float)$h['g'][$k]['target'])];
          $ch = array_filter($ch, function ($x) { return count($x) > 1; });
          if ($ch): ?><div class="gl-ch" data-ch="<?= e(json_encode($ch, JSON_UNESCAPED_UNICODE)) ?>"><label class="label" for="gl-chs"><?= e(t('تطور المقياس')) ?></label><select id="gl-chs" class="input"><?php foreach ($ch as $k => $x): ?><option value="<?= e($k) ?>"><?= e($metrics[$k]['label']) ?></option><?php endforeach; ?></select><figure class="glx-line"><div></div><figcaption><span><i></i><?= e(t('المُنجَز')) ?></span><span><i class="tg"></i><?= e(t('الهدف')) ?></span></figcaption></figure></div><?php endif; ?>
          <div class="space-y-4">
            <?php foreach ($history as $hm => $h): $g = $h['g']; $hitN = 0; $known = 0; $rows = [];
              foreach ($metrics as $k => $mt) { if (!isset($g[$k])) continue; $a = $g[$k]['achieved'] === null ? null : (float)$g[$k]['achieved']; $s = rp_goal_state($mt['lower'], (float)$g[$k]['target'], $a, 1.0); $rows[$k] = [$a, $s]; if ($a !== null) { $known++; if ($s === 'hit') $hitN++; } } ?>
              <div>
                <div class="flex items-center gap-2"><?php if ($hm >= $minMonth): ?><a class="link text-sm sl-tap" href="<?= e(url('goals', ['m' => $hm])) ?>"><?= e($mLabel($hm)) ?></a><?php else: ?><b class="text-sm text-ink-700"><?= e($mLabel($hm)) ?></b><?php endif; ?>
                  <?php if ($known): ?><span class="ms-auto text-[11px] rounded-full px-2 py-0.5 <?= $hitN === $known ? 'bg-lime-50 text-lime-700' : ($hitN ? 'bg-amber-50 text-amber-700' : 'bg-red-50 text-red-700') ?>"><?= e(t('تحقّق %s من %s', $hitN, $known)) ?></span><?php endif; ?></div>
                <?php if (!$h['settled']): ?><p class="text-[11px] text-ink-500"><?= e(t('تُحفظ النتيجة النهائية بعد 3 أيام من نهاية الشهر.')) ?></p><?php endif; ?>
                <ul class="mt-1 space-y-1">
                  <?php foreach ($rows as $k => [$a, $s]): ?>
                    <li class="flex items-center gap-2 text-xs">
                      <span class="<?= $a === null ? 'text-ink-400' : ($s === 'hit' ? 'text-lime-700' : 'text-red-600') ?>"><span aria-hidden="true"><?= $a === null ? '•' : ($s === 'hit' ? '✓' : '✗') ?></span><span class="sr-only"><?= e($names[$s][0]) ?></span></span>
                      <span class="text-ink-700"><?= e($metrics[$k]['label']) ?></span>
                      <span class="ms-auto text-ink-500 tabular-nums"><bdi><?= e($a === null ? '-' : $fmtVal($k, $a)) ?></bdi> / <bdi><?= e($fmtVal($k, (float)$g[$k]['target'])) ?></bdi></span>
                    </li>
                  <?php endforeach; ?>
                </ul>
              </div>
            <?php endforeach; ?>
          </div>
          <?php if ($moreHist): ?><p class="text-[11px] text-ink-500 mt-3"><?= e(t('المعروض آخر 6 أشهر فيها أهداف.')) ?></p><a class="btn-ghost mt-2" href="<?= e(url('goals', ['m' => $month, 'hist' => 'all'])) ?>#gl-hist"><?= e(t('عرض كل الأشهر')) ?></a><?php endif; ?>
        </section>
      </div>
    </div>
    </div>
    <script src="assets/goals.js?v=<?= asset_v('assets/goals.js') ?>" defer></script>
    <?php
});
