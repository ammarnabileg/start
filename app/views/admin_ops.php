<?php /** نظرة عامة: المهام الدورية وتكلفة الذكاء الاصطناعي */
$ago = function (?string $u) { return $u ? act_ago($u) : t('لا يوجد'); }; $jg = $cst['jobs']['g'] ?? []; $jl = po_job_groups(); $jl['other'] = [t('خطوات أخرى'), []];
$stl = ['ok' => ['ok', t('يعمل')], 'warn' => ['warn', t('يعمل، وفيه خطوات فشلت')], 'stop' => ['danger', t('التشغيل متوقف')], 'part' => ['warn', t('آخر جولة لم تكتمل')], 'never' => ['danger', t('لم يعمل بعد')]][$cst['st']]; $hist = $cst['jobs']['h'] ?? []; ?>
<div class="grid lg:grid-cols-2 gap-4 mb-6">
  <section class="card p-5" id="jobs" aria-labelledby="po-j"><div class="flex flex-wrap items-center gap-2 mb-1"><h2 id="po-j" class="font-bold text-ink-900 flex-1"><?= e(t('المهام الدورية')) ?></h2><span class="ds-status ds-status--<?= $stl[0] ?>"><?= e($stl[1]) ?></span></div>
    <p class="text-xs text-ink-500 mb-3"><?= e($cst['last'] ? t('آخر جولة مكتملة: %s', $ago($cst['last'])) : t('لم تكتمل أي جولة بعد.')) ?><?php if ($hist): $hl = end($hist); ?> · <?= e(t('مدتها بالدقائق: %s', max(1, (int)round($hl[1] / 60)))) ?><?php endif; ?></p>
    <?php if ($cst['st'] === 'stop' || $cst['st'] === 'never'): ?><p class="text-sm text-red-700 mb-3"><?= e(t('لا تعمل التقارير والتنبيهات والحملات المجدولة حتى يعود. راجع المهمة المجدولة في لوحة الاستضافة.')) ?></p><?php endif; ?>
    <?php if (!$jg): ?><p class="text-sm text-ink-500"><?= e(t('تظهر حالة كل مهمة بعد أول جولة مكتملة.')) ?></p><?php endif; ?>
    <ul class="po-j"><?php foreach ($jl as $k => [$l]): if (!($g = $jg[$k] ?? null) || ($k === 'other' && empty($g['bad']))) continue; $opBad = (array)($g['bad'] ?? []); $wn = []; foreach ($opBad as $ws) foreach ((array)$ws as $x) if ($x) $wn[$x] = $wsn[$x] ?? '#' . $x; ?>
      <li><span class="<?= $opBad ? 'text-amber-700' : 'text-brand-600' ?>"><?= ui_icon($opBad ? 'alert' : 'check', 'w-4 h-4') ?><span class="sr-only"><?= e($opBad ? t('فشلت') : t('سليم')) ?></span></span><span><b><?= e($l) ?></b><?php if ($opBad): ?><small><?= e(t('فشلت %s.', $ago($g['err'] ?? null))) ?> <?= e(t('آخر جولة بلا أخطاء: %s', $ago($g['ok'] ?? null))) ?><?php if ($wn): ?> · <?= e(implode(is_rtl() ? '، ' : ', ', $wn)) ?><?php endif; ?> · <code dir="ltr"><?= e(implode(', ', array_keys($opBad))) ?></code></small><?php endif; ?></span></li><?php endforeach; ?></ul>
    <?php if (count($hist) > 1): $hm = max(1, max(array_column($hist, 1))); ?><p class="text-xs text-ink-500 mt-4 mb-1"><?= e(t('مدة آخر الجولات، والبرتقالي فيه خطوات فشلت')) ?></p>
      <div class="po-h" dir="ltr" role="img" aria-label="<?= e(t('عدد الجولات المعروضة: %s، منها جولات فيها خطوات فشلت: %s', count($hist), count(array_filter($hist, function ($h) { return $h[2] > 0; })))) ?>"><?php foreach ($hist as $h): ?><i class="<?= $h[2] ? 'b' : '' ?>" style="height:<?= max(8, (int)round($h[1] / $hm * 100)) ?>%" title="<?= e(adm_time($h[0]) . ' · ' . t('بالثواني: %s', $h[1])) ?>"></i><?php endforeach; ?></div><?php endif; ?>
  </section>
  <section class="card p-5" id="aicost" aria-labelledby="po-a"><h2 id="po-a" class="font-bold text-ink-900 mb-1"><?= e(t('تكلفة الذكاء الاصطناعي لكل شركة')) ?></h2>
    <?php $sum = array_sum(array_column($costs, 'c30')); $prev = array_sum(array_column($costs, 'p30')); $m = function (float $v) { return "\u{2066}$" . number_format($v, $v > 0 && $v < 0.1 ? 3 : 2) . "\u{2069}"; }; $mx = max(0.0001, $costs ? max(array_column($costs, 'c30')) : 0); ?>
    <p class="text-xs text-ink-500 mb-3"><?= e(t('آخر 30 يومًا: %s · الثلاثون السابقة: %s. التكلفة محسوبة من أسعار الموديلات، وقد تختلف قليلًا عن فاتورة المزوّد.', $m($sum), $m($prev))) ?></p>
    <?php if (!$costs): ?><p class="text-sm text-ink-500"><?= e(t('لم تستخدم أي شركة الذكاء الاصطناعي خلال 60 يومًا.')) ?></p><?php endif; ?>
    <ul class="po-c"><?php foreach ($costs as $i => $c): if ($i === 8): ?></ul><details><summary class="adx-sum text-sm link"><?= e(t('عرض بقية الشركات (%s)', count($costs) - 8)) ?></summary><ul class="po-c"><?php endif; ?>
      <li><div class="flex items-baseline gap-2"><a class="flex-1 min-w-0 truncate hover:underline" href="<?= e(url('admin_activity', ['w' => '#' . (int)$c['id']])) ?>"><?= e($c['name']) ?></a><bdi class="font-bold text-ink-900" dir="ltr"><?= e($m($c['c30'])) ?></bdi></div>
        <?= an_hbar($c['c30'], $mx, $c['spike'] ? 'po-sp' : 'bg-brand-500') ?>
        <small><?= e(t('الطلبات: %s · الثلاثون السابقة: %s · آخر 24 ساعة: %s', number_format((int)$c['n30']), $m($c['p30']), $m($c['d1']))) ?></small>
        <?php if ($c['spike']): ?><small class="text-amber-700 font-semibold"><?= e(t('ارتفاع غير معتاد: متوسط اليوم في الأسبوعين السابقين %s', $m($c['avg14']))) ?></small><?php endif; ?></li><?php endforeach; ?></ul><?php if (count($costs) > 8) echo '</details>'; ?>
  </section>
</div>
