<?php
/** نتائج الحملات بعد العميل، وخطة الإنفاق الشهرية. كل الأرقام من سجل العملاء ومن المنصة: لا تقدير بلا إشارة، ولا تغيير على أي حملة */

/** عملاء الإعلانات في الفترة حسب الحملة: أول تواصل بشري، ومدة الإغلاق، وأسباب الخسارة. المكسوبة قبل تسجيل وقت الكسب لا تدخل في المدة */
function adg_leads(array $ids, string $from, string $to): array
{
    $ids = array_values(array_unique(array_filter(array_map('strval', $ids), 'strlen'))); if (!$ids) return [];
    $a = crm_local_dt($from); $b = date('Y-m-d H:i:s', strtotime(crm_local_dt($to) . ' +1 day')); $o = [];
    $st = db()->prepare("SELECT l.ad_campaign c, l.stage, l.lost_reason, COALESCE(l.deal_value, 0) v,
            TIMESTAMPDIFF(MINUTE, l.created_at, (SELECT MIN(x.created_at) FROM crm_acts x WHERE x.workspace_id = l.workspace_id AND x.lead_id = l.id AND x.user_id IS NOT NULL AND x.kind IN ('call','wa','email','meet') AND x.created_at >= l.created_at)) f,
            TIMESTAMPDIFF(MINUTE, l.created_at, NOW()) age, IF(l.stage = 'won' AND l.won_at > l.created_at, TIMESTAMPDIFF(HOUR, l.created_at, l.won_at), NULL) h
        FROM crm_leads l WHERE l.workspace_id = ? AND l.source = 'ads' AND l.ad_campaign IN (" . implode(',', array_fill(0, count($ids), '?')) . ') AND l.created_at >= ? AND l.created_at < ?');
    $st->execute(array_merge([(int)ws('id')], $ids, [$a, $b]));
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $o[(string)$r['c']][] = $r;
    return $o;
}
function adg_median(array $v): ?float { if (!$v) return null; sort($v); $n = count($v); $m = intdiv($n, 2); return $n % 2 ? (float)$v[$m] : ($v[$m - 1] + $v[$m]) / 2; }
/** @return array n، q مؤهلون، w صفقات، v قيمتها، nv بلا قيمة، wrong غير مناسبين، lost خسائر، why أسبابها، f وسيط أول رد بالدقائق، fn من رُدّ عليهم، wait بلا رد، h وسيط الإغلاق بالساعات، hn، fast وslow [عددهم، صفقاتهم] */
function adg_stats(array $rows): array
{
    $s = ['n' => count($rows), 'q' => 0, 'w' => 0, 'v' => 0.0, 'nv' => 0, 'wrong' => 0, 'lost' => 0, 'why' => [], 'wait' => 0, 'fast' => [0, 0], 'slow' => [0, 0]]; $f = $h = []; $ql = ads_qualified_stages();
    foreach ($rows as $r) {
        $won = $r['stage'] === 'won'; if (in_array($r['stage'], $ql, true)) $s['q']++;
        if ($won) { $s['w']++; $s['v'] += (float)$r['v']; if ((float)$r['v'] <= 0) $s['nv']++; }
        if ($r['stage'] === 'lost') { $s['lost']++; $k = (string)$r['lost_reason']; $s['why'][$k] = ($s['why'][$k] ?? 0) + 1; if ($k === 'wrong') $s['wrong']++; }
        if ($r['f'] !== null) { $f[] = (int)$r['f']; $g = (int)$r['f'] <= 60 ? 'fast' : 'slow'; $s[$g][0]++; if ($won) $s[$g][1]++; } elseif ($r['stage'] === 'new') $s['wait']++;
        if ($r['h'] !== null) $h[] = (int)$r['h'];
    }
    arsort($s['why']);
    return $s + ['f' => adg_median($f), 'fn' => count($f), 'h' => adg_median($h), 'hn' => count($h)];
}
/** مدة مقروءة من الدقائق */
function adg_span(?float $m): string
{
    if ($m === null) return '-'; if ($m < 1) return t('أقل من دقيقة');
    if ($m < 90) return t('%s دقيقة', (int)round($m)); if ($m < 2880) return t('%s ساعة', rtrim(rtrim(number_format($m / 60, 1), '0'), '.')); return t('%s يوم', rtrim(rtrim(number_format($m / 1440, 1), '0'), '.'));
}
/** بطاقة صفحة الحملة: سرعة الرد وأثرها، ومدة الإغلاق، ولماذا خسرنا */
function adg_card(string $cid, string $from, string $to): string
{
    try { $rows = adg_leads([$cid], $from, $to)[$cid] ?? []; } catch (Throwable $e) { error_log('ad growth: ' . $e->getMessage()); return ''; }
    if (!$rows) return ''; $s = adg_stats($rows); $rs = crm_lost_reasons(true); $pc = function (int $a, int $b): string { return $b ? round($a / $b * 100) . '%' : '-'; };
    $h = '<section class="card p-5"><h2 class="font-bold text-ink-900">' . e(t('جودة عملاء الحملة')) . '</h2><p class="text-xs text-ink-600 mt-1">' . e(t('من سجل العملاء عندك. أول رد هو أول مكالمة أو رسالة أو اجتماع سجّله أحد الفريق.')) . '</p><ol class="ads-fn adg-4">';
    foreach ([[t('وسيط أول رد'), adg_span($s['f']), $s['fn'] ? t('من %s عميل', $s['fn']) : t('لا ردود مسجلة')], [t('ينتظرون الرد'), (string)$s['wait'], t('عملاء جدد بلا تواصل مسجل')],
        [t('وسيط مدة الإغلاق'), $s['h'] === null ? '-' : adg_span($s['h'] * 60), $s['hn'] ? t('من %s صفقة', $s['hn']) : t('لا صفقات بوقت مسجل')], [t('غير مناسبين'), $pc($s['wrong'], $s['n']), t('%s من %s عميل', $s['wrong'], $s['n'])]] as [$l, $v, $n])
        $h .= '<li><span>' . e($l) . '</span><b><bdi>' . e($v) . '</bdi></b><small>' . e($n) . '</small></li>';
    $h .= '</ol>'; [$fa, $sl] = [$s['fast'], $s['slow']];
    if ($fa[0] >= 10 && $sl[0] >= 10) $h .= '<p class="text-sm text-ink-800 mt-3">' . e(t('من رددت عليهم خلال ساعة أغلقت منهم %s، ومن تأخر الرد عليهم %s. الفرق ارتباط وليس دليلًا قاطعًا.', $pc($fa[1], $fa[0]), $pc($sl[1], $sl[0]))) . '</p>';
    elseif ($s['fn']) $h .= '<p class="text-xs text-ink-600 mt-3">' . e(t('أثر سرعة الرد يظهر بعد 10 عملاء رُدّ عليهم خلال ساعة و10 بعدها.')) . '</p>';
    if ($s['why']) {
        $h .= '<h3 class="font-semibold text-ink-900 text-sm mt-4">' . e(t('أسباب الخسارة')) . '</h3><ul class="adg-why">';
        foreach (array_slice($s['why'], 0, 5, true) as $k => $n) $h .= '<li><span>' . e($k === '' ? t('بلا سبب مسجل') : ($rs[$k] ?? t('سبب محذوف'))) . '</span><i style="--w:' . round($n / $s['lost'] * 100) . '%"></i><b>' . (int)$n . '</b></li>';
        $h .= '</ul>';
    }
    return $h . '</section>';
}

/* ---------- خطة الإنفاق ---------- */
function adg_plan(int $wid): array { $p = json_decode((string)setting('adg_plan_' . $wid, ''), true); return is_array($p) ? $p : []; }
/** أشهر الربع المعروض: من الشهر الحالي وشهران بعده */
function adg_months(): array { $d = new DateTime('first day of this month', new DateTimeZone(site_timezone())); $o = []; for ($i = 0; $i < 3; $i++) { $o[] = $d->format('Y-m'); $d->modify('+1 month'); } return $o; }
function adg_month(string $m): string { [$y, $n] = array_map('intval', explode('-', $m)); $en = lang() === 'en'; return ($en ? ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'] : ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'])[$n - 1] . ' ' . $y; }
function adg_num($v): ?float { $s = strtr(trim(is_scalar($v) ? (string)$v : ''), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', ',' => '', '٬' => '', '٫' => '.']); return $s === '' ? 0.0 : (is_numeric($s) && (float)$s >= 0 && (float)$s <= 1e10 ? round((float)$s, 2) : null); }
/** المتوقع لآخر الشهر: ما أُنفق حتى نهاية أمس + متوسط آخر 7 أيام كاملة × الأيام الباقية ومنها اليوم */
function adg_forecast(float $done, float $week, int $left): float { return $done + $week / 7 * $left; }
/** @return array{0:array<string,array{spend:float,res:float}>,1:bool} حسب العملة */
function adg_sum(Zernio $z, string $from, string $to, ?array $al): array
{
    $fxd = (string)getenv('UI_FIXTURES'); $more = false;
    $l = $fxd !== '' && is_file($fxd . '/ads.json') ? (array)(json_decode((string)file_get_contents($fxd . '/ads.json'), true)['campaigns'] ?? []) : ads_campaigns_all($z, ['fromDate' => $from, 'toDate' => $to], $more);
    $o = []; foreach ($l as $c) {
        if ($al !== null && !in_array((string)($c['platformAdAccountId'] ?? ''), $al, true)) continue; $cur = strtoupper((string)($c['currency'] ?? '')); if ($cur === '') continue; $m = (array)($c['metrics'] ?? []);
        $o[$cur]['spend'] = ($o[$cur]['spend'] ?? 0.0) + (float)($m['spend'] ?? 0); $o[$cur]['res'] = ($o[$cur]['res'] ?? 0.0) + (float)($m['conversions'] ?? 0);
    }
    return [$o, $more];
}
function adg_plan_save(int $wid, array $p): array
{
    if (!can('ads.spend')) return [false, t('تعديل الخطة لمن لديه صلاحية الإنفاق.')];
    $cur = strtoupper((string)(is_string($p['cur'] ?? null) ? $p['cur'] : '')); if (!preg_match('/^[A-Z]{3}$/', $cur)) return [false, t('اختر العملة.')];
    $in = []; foreach (adg_months() as $m) { $s = adg_num($p['s'][$m] ?? ''); $r = adg_num($p['r'][$m] ?? ''); if ($s === null || $r === null) return [false, t('اكتب الأرقام صحيحة وغير سالبة.')]; $in[$m] = [$s, $r]; }
    setting_json_edit('adg_plan_' . $wid, function (array $a) use ($cur, $in) { foreach ($in as $m => $x) { if ($x[0] > 0 || $x[1] > 0) $a[$cur][$m] = $x; else unset($a[$cur][$m]); } if (empty($a[$cur])) unset($a[$cur]); return $a; });
    log_activity('ads.plan', $cur); return [true, t('حُفظت الخطة.')];
}
function adg_plan_render(?Zernio $z, ?string $err): void
{
    $wid = (int)ws('id'); $back = url('ad_builder', ['view' => 'plan']);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { [$ok, $m] = adg_plan_save($wid, $_POST); flash($ok ? 'success' : 'error', $m); redirect($back); }
    $tz = new DateTimeZone(site_timezone()); $now = new DateTime('now', $tz); $ms = adg_months(); $dim = (int)$now->format('t'); $day = (int)$now->format('j'); $left = $dim - $day + 1;
    $y = (clone $now)->modify('-1 day')->format('Y-m-d'); $first = $now->format('Y-m-01'); $mtd = $wk = []; $more = false; $al = null;
    if ($z && !$err) try {
        $al = ads_allowed_ids($z); if ($day > 1) [$mtd, $more] = adg_sum($z, $first, $y, $al);
        [$wk, $m2] = adg_sum($z, (clone $now)->modify('-7 day')->format('Y-m-d'), $y, $al); $more = $more || $m2;
    } catch (ZernioException $e) { $err = ads_err($e); }
    $plan = adg_plan($wid); $curs = array_values(array_unique(array_merge(array_keys($mtd), array_keys($wk), array_keys($plan)))); $can = can('ads.spend');
    render(t('خطة الإنفاق'), 'ads', function () use ($err, $curs, $plan, $mtd, $wk, $left, $dim, $day, $ms, $more, $al, $can, $now) { ?>
    <div class="space-y-5">
      <?php if ($err) error_box($err); ?>
      <div class="ui-head"><p class="!mt-0"><?= e(t('ضع هدفًا لكل شهر، وتابع أين ستصل بنهايته لو استمر الإنفاق كما هو. لا تتغير ميزانية أي حملة من هنا.')) ?></p><a class="btn-ghost" href="<?= e(url('ad_builder')) ?>"><?= ui_icon('megaphone', 'w-4 h-4') ?><?= e(t('عرض الحملات')) ?></a></div>
      <?php if ($al !== null): ?><p class="text-sm rounded-xl border border-amber-200 bg-amber-50 text-amber-900 px-4 py-2.5"><?= e(t('الأرقام لحساباتك المسموح بها فقط، والهدف للشركة كلها، فقد يظهر الإنفاق أقل من الواقع.')) ?></p><?php endif; ?>
      <?php if ($more): ?><p class="text-sm rounded-xl border border-amber-200 bg-amber-50 text-amber-900 px-4 py-2.5" role="status"><?= e(t('حملاتك كثيرة ولم تُحسب كلها، فالإنفاق الفعلي أعلى من المعروض.')) ?></p><?php endif; ?>
      <?php if (!$curs && !$err): ?><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('money', 'w-7 h-7') ?></div><h3><?= e(t('لا إنفاق لعرضه بعد')) ?></h3><p><?= e(t('اربط حساب إعلانات أو أطلق حملة، ثم ضع هدفك هنا.')) ?></p></div><?php endif; ?>
      <?php foreach ($curs as $cur): $cur = (string)$cur; $P = (array)($plan[$cur] ?? []); [$gs, $gr] = $P[$ms[0]] ?? [0, 0]; $has = !$err; ?>
      <section class="card p-5">
        <div class="flex flex-wrap items-baseline gap-2"><h2 class="font-bold text-ink-900" dir="ltr"><?= e($cur) ?></h2><p class="text-xs text-ink-600"><?= e(t('اليوم %s من %s في الشهر', $day, $dim)) ?></p></div>
        <?php if ($has): foreach ([[t('الإنفاق'), (float)($mtd[$cur]['spend'] ?? 0), (float)($wk[$cur]['spend'] ?? 0), (float)$gs, 1], [t('التحويلات'), (float)($mtd[$cur]['res'] ?? 0), (float)($wk[$cur]['res'] ?? 0), (float)$gr, 0]] as [$l, $dn, $w, $g, $money]):
          $fc = adg_forecast($dn, $w, $left); $f = function (float $v) use ($money, $cur) { return $money ? ads_money($v, $cur) : ads_num(round($v)); }; $r = $g > 0 ? $fc / $g : 0; ?>
        <div class="adg-pl"><div class="adg-pl-h"><b><?= e($l) ?></b><span><?= e(t('حتى أمس')) ?> <bdi dir="ltr"><?= e($f($dn)) ?></bdi></span><span><?= e(t('المتوقع لنهاية الشهر')) ?> <bdi dir="ltr"><?= e($f($fc)) ?></bdi></span><?php if ($g > 0): ?><span><?= e(t('هدف الشهر')) ?> <bdi dir="ltr"><?= e($f($g)) ?></bdi></span><?php endif; ?></div>
          <?php if ($g > 0): ?><div class="adg-bar" aria-hidden="true"><i style="width:<?= min(100, round($dn / $g * 100, 1)) ?>%"></i><u style="inset-inline-start:<?= min(100, round($r * 100, 1)) ?>%"></u></div>
          <p class="text-sm <?= $money ? ($r > 1.1 ? 'text-red-700' : 'text-ink-700') : ($r < .9 ? 'text-red-700' : 'text-ink-700') ?>"><?php $gap = $f(abs($fc - $g)); echo e(abs($r - 1) <= .1 ? t('على المسار: الفرق المتوقع عن الهدف %s.', $gap) : ($r > 1 ? t('المتوقع أعلى من الهدف بمقدار %s.', $gap) : t('المتوقع أقل من الهدف بمقدار %s.', $gap))); if ($money && $g > $dn) echo ' ' . e(t('المتاح لكل يوم باقٍ: %s.', $f(($g - $dn) / $left))); elseif ($money) echo ' ' . e(t('تجاوز الإنفاق هدف الشهر.')); ?></p><?php else: ?><p class="text-xs text-ink-600"><?= e(t('لا هدف لهذا الشهر.')) ?></p><?php endif; ?></div>
        <?php endforeach; endif; ?>
        <form method="post" class="mt-4"><?= csrf_field() ?><input type="hidden" name="cur" value="<?= e($cur) ?>">
          <div class="adg-q"><?php foreach ($ms as $m): $x = $P[$m] ?? [0, 0]; $lb = adg_month($m); ?><fieldset><legend><?= e($lb) ?></legend>
            <label><?= e(t('هدف الإنفاق')) ?><input class="input" inputmode="decimal" dir="ltr" name="s[<?= e($m) ?>]" value="<?= $x[0] > 0 ? e((string)$x[0]) : '' ?>" <?= $can ? '' : 'disabled' ?>></label>
            <label><?= e(t('هدف التحويلات')) ?><input class="input" inputmode="numeric" dir="ltr" name="r[<?= e($m) ?>]" value="<?= $x[1] > 0 ? e((string)$x[1]) : '' ?>" <?= $can ? '' : 'disabled' ?>></label></fieldset><?php endforeach; ?></div>
          <div class="flex flex-wrap items-center gap-3 mt-3"><?php if ($can): ?><button class="btn-primary"><?= e(t('حفظ الخطة')) ?></button><?php endif; $ts = array_sum(array_map(function ($m) use ($P) { return (float)($P[$m][0] ?? 0); }, $ms)); if ($ts > 0): ?><span class="text-sm text-ink-700"><?= e(t('إجمالي الأشهر الثلاثة: %s', ads_money($ts, $cur))) ?></span><?php endif; ?></div></form>
      </section>
      <?php endforeach; ?>
      <?php if ($curs): ?><p class="text-xs text-ink-600"><?= e(t('التوقع = ما أُنفق حتى أمس + متوسط آخر 7 أيام كاملة لكل يوم باقٍ. تتغير الأرقام إن أوقفت حملة أو غيّرت ميزانيتها.')) ?></p><?php endif; ?>
    </div><?php });
}
/** مقارنة الحملات بما جاء منها في سجل العملاء */
function adg_results_render(?Zernio $z, ?string $err, string $range): void
{
    if (!ads_sales_ok()) { flash('error', t('مالكش صلاحية.')); redirect(url('ad_builder')); }
    [$from, $to] = ads_date_range($range); $rows = []; $more = false; $dc = strtoupper((string)setting('crm_currency_' . (int)ws('id'), ''));
    if ($z && !$err) try {
        $fxd = (string)getenv('UI_FIXTURES'); $all = $fxd !== '' && is_file($fxd . '/ads.json') ? (array)(json_decode((string)file_get_contents($fxd . '/ads.json'), true)['campaigns'] ?? []) : ads_campaigns_all($z, ['fromDate' => $from, 'toDate' => $to], $more); $al = ads_allowed_ids($z);
        if ($al !== null) $all = array_values(array_filter($all, function ($c) use ($al) { return in_array((string)($c['platformAdAccountId'] ?? ''), $al, true); }));
        $L = adg_leads(array_column($all, 'platformCampaignId'), $from, $to);
        foreach ($all as $c) { $id = (string)($c['platformCampaignId'] ?? ''); if (empty($L[$id])) continue; $sp = (float)($c['metrics']['spend'] ?? 0); $cu = strtoupper((string)($c['currency'] ?? '')); $s = adg_stats($L[$id]);
            $rows[] = $s + ['id' => $id, 'name' => (string)($c['campaignName'] ?? $id), 'pf' => (string)($c['platform'] ?? ''), 'cur' => $cu, 'sp' => $sp, 'roas' => $sp > 0 && $dc !== '' && $dc === $cu && $s['v'] > 0 ? $s['v'] / $sp : null]; }
        usort($rows, function ($a, $b) { return [$b['w'], $b['q'], $b['n']] <=> [$a['w'], $a['q'], $a['n']]; });
    } catch (ZernioException $e) { $err = ads_err($e); }
    $u = function (string $r) { return url('ad_builder', ['view' => 'results', 'r' => $r]); };
    render(t('العملاء من كل حملة'), 'ads', function () use ($z, $err, $rows, $range, $from, $to, $u, $more, $dc) { ?>
    <div class="space-y-5">
      <?php if ($err) error_box($err); ?>
      <div class="ui-head"><p class="!mt-0"><?= e(t('أي حملة جلبت عملاء مناسبين وصفقات، لا نقرات فقط.')) ?></p><a class="btn-ghost" href="<?= e(url('ad_builder')) ?>"><?= ui_icon('megaphone', 'w-4 h-4') ?><?= e(t('عرض الحملات')) ?></a></div>
      <nav class="ui-tabs" aria-label="<?= e(t('الفترة')) ?>"><?php foreach (ads_date_presets() as $k => $v): ?><a href="<?= e($u((string)$k)) ?>" <?= (string)$k === $range ? 'aria-current="page"' : '' ?>><?= e($v) ?></a><?php endforeach; ?></nav>
      <p class="text-xs text-ink-600"><?= e(ads_period_text($from, $to)) ?><?php if ($more): ?> · <?= e(t('حملاتك كثيرة ولم تُعرض كلها.')) ?><?php endif; ?></p>
      <?php if (!$rows && !$err): ?><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('users', 'w-7 h-7') ?></div><h3><?= e(t('لا عملاء من الحملات في هذه الفترة')) ?></h3><p><?= e(t('يظهر هنا من ملأ نموذج إعلان وحُفظ في العملاء. جرّب فترة أطول.')) ?></p></div>
      <?php elseif ($rows): ?><?= adi_compare(array_column($rows, 'id'), $from, $to) ?><section class="card overflow-hidden"><div class="overflow-x-auto"><table class="w-full text-sm adg-t"><thead><tr><?php foreach ([t('الحملة'), t('الإنفاق'), t('العملاء'), t('مؤهلون'), t('غير مناسبين'), t('أول رد'), t('الصفقات'), t('مدة الإغلاق'), t('العائد')] as $h): ?><th scope="col"><?= e($h) ?></th><?php endforeach; ?></tr></thead><tbody>
        <?php foreach ($rows as $r): ?><tr><th scope="row"><a class="link" href="<?= e(url('ad_campaign', ['id' => $r['id'], 'pf' => $r['pf'], 'r' => $range])) ?>" dir="auto"><?= e($r['name']) ?></a><small><?= e(ads_platform_label($r['pf'])) ?></small></th>
          <td dir="ltr"><?= e(ads_money($r['sp'], $r['cur'] ?: null)) ?></td><td><?= (int)$r['n'] ?></td><td><?= (int)$r['q'] ?> <small><?= round($r['q'] / $r['n'] * 100) ?>%</small></td><td><?= (int)$r['wrong'] ?> <small><?= round($r['wrong'] / $r['n'] * 100) ?>%</small></td><td><?= e(adg_span($r['f'])) ?></td><td><?= (int)$r['w'] ?></td><td><?= e($r['h'] === null ? '-' : adg_span($r['h'] * 60)) ?></td><td><?= $r['roas'] !== null ? '<bdi dir="ltr">' . e(number_format($r['roas'], 2)) . 'x</bdi>' : '-' ?></td></tr><?php endforeach; ?></tbody></table></div></section>
      <p class="text-xs text-ink-600"><?= e(t('العائد = قيمة الصفقات ÷ الإنفاق، ويظهر عندما تكون عملة الصفقات عندك هي عملة الحساب الإعلاني نفسها. الصفقات بلا قيمة لا تدخل فيه.')) ?><?php if ($dc === ''): ?> <?= e(t('حدد عملة الصفقات من إعدادات العملاء ليظهر العائد.')) ?><?php endif; ?></p><?php endif; ?>
      <?= adst_html($z, !empty($_GET['stages'])) ?>
    </div><?php });
}
