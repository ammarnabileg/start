<?php
/* معرض الإعلانات: كل إعلان بصورته ونصه ورقمه، لا الحملة وحدها. قراءة فقط */

/** إعلانات الفترة مع أرقامها. $more = يوجد أكثر مما جُلب */
function ad_gallery_fetch(Zernio $z, array $filters, ?bool &$more = null, ?bool &$late = null, int $maxPages = 3): array
{
    $fx = (string)getenv('UI_FIXTURES'); $more = false; $late = false; $out = []; $seen = [];
    for ($p = 1; $p <= $maxPages; $p++) {
        $r = $fx !== '' && is_file($fx . '/ad_list.json') ? (array)json_decode((string)file_get_contents($fx . '/ad_list.json'), true)
            : $z->request('GET', '/v1/ads', ['page' => $p, 'limit' => 500, 'source' => 'all'] + $filters + ['profileId' => zernio_profile()]);
        if (!empty($r['backfillPending'])) $late = true; // المنصة ما زالت ترسل الأيام الأقدم
        $l = array_filter((array)($r['ads'] ?? []), 'is_array');
        foreach ($l as $a) { // حساب مربوط باتصالين يعيد الإعلان مرتين
            $k = ads_family((string)($a['platform'] ?? '')) . '|' . (string)(($a['platformAdId'] ?? '') ?: ($a['_id'] ?? '')) . '|' . round((float)($a['metrics']['spend'] ?? 0), 2) . '|' . (int)($a['metrics']['impressions'] ?? 0);
            if (isset($seen[$k])) continue; $seen[$k] = 1; $out[] = $a;
        }
        $pages = (int)($r['pagination']['pages'] ?? 1); $more = $p < $pages;
        if (!$l || !$more) break;
    }
    return $out;
}

/** ما تحتاجه البطاقة من الإعلان */
function ad_gallery_row(array $a): array
{
    $c = (array)($a['creative'] ?? []); $m = (array)($a['metrics'] ?? []); $url = function (...$l) { foreach ($l as $u) if (is_string($u) && preg_match('~^https?://~i', $u)) return $u; return ''; };
    $str = function (...$l) { foreach ($l as $s) if (is_string($s) && trim($s) !== '') return trim($s); return ''; };
    $im = (int)($m['impressions'] ?? 0); $ck = (int)($m['clicks'] ?? 0); $rs = ads_results($m); $sp = (float)($m['spend'] ?? 0);
    return ['name' => (string)($a['name'] ?? ''), 'pf' => (string)($a['platform'] ?? ''), 'st' => strtolower((string)($a['status'] ?? '')), 'cur' => (string)($a['currency'] ?? ''),
        'acc' => (string)($a['platformAdAccountId'] ?? ''), 'accn' => (string)($a['platformAdAccountName'] ?? ''), 'vid' => (string)(is_scalar($c['videoId'] ?? '') ? $c['videoId'] ?? '' : ''), 'g' => ads_goal_class($a), 'goal' => (string)(is_scalar($a['goal'] ?? '') ? $a['goal'] ?? '' : ''), 'conv' => (float)($m['conversions'] ?? 0), 'eng' => (float)($m['engagement'] ?? 0), 'isE' => ads_goal_class($a) === 'result' && stripos((string)(is_scalar($a['goal'] ?? '') ? $a['goal'] ?? '' : '') . ' ' . (is_scalar($a['platformObjective'] ?? '') ? $a['platformObjective'] ?? '' : ''), 'engagement') !== false, 'cid' => (string)($a['platformCampaignId'] ?? ''), 'cn' => (string)($a['campaignName'] ?? ''),
        'img' => $url($c['imageUrl'] ?? null, $c['thumbnailUrl'] ?? null, $c['mediaUrls'][0] ?? null, $c['carouselCards'][0]['imageUrl'] ?? null, $c['pinterestImageUrl'] ?? null),
        'video' => !empty($c['videoId']) || !empty($c['videoUrl']) || !empty($c['youtubeVideoIds']), 'cards' => count((array)($c['carouselCards'] ?? [])),
        'head' => $str($c['headline'] ?? null, $c['googleHeadline'] ?? null, $c['googleHeadlines'][0] ?? null, $c['pinterestTitle'] ?? null),
        'body' => $str($c['body'] ?? null, $c['googleDescription'] ?? null, $c['googleDescriptions'][0] ?? null, $c['pinterestDescription'] ?? null),
        'spend' => $sp, 'imp' => $im, 'clicks' => $ck, 'ctr' => $im > 0 ? $ck / $im * 100 : 0.0, 'res' => $rs, 'kind' => ads_result_kind($m), 'cpr' => $rs > 0 ? $sp / $rs : 0.0];
}

function ad_gallery_render(?Zernio $z, ?string $err, array $q): void
{
    $sts = ['active', 'paused', 'pending_review', 'rejected', 'completed', 'cancelled', 'error']; $sorts = ['spend' => t('الأعلى إنفاقًا'), 'res' => t('الأكثر نتائج'), 'ctr' => t('الأعلى نسبة نقر')];
    $sort = is_string($_GET['by'] ?? null) && isset($sorts[$_GET['by']]) ? $_GET['by'] : 'spend'; $late = false; [$from, $to] = ads_date_range($q['r']); $rows = []; $more = false; $adAcc = [];
    if ($z && !$err) try {
        $cons = ads_connections($z); $ok = ads_allowed_ids($z);
        foreach ($cons as $c) { try { foreach (ads_ad_accounts($z, (string)$c['_id']) as $a) $adAcc[(string)($a['id'] ?? '')] = (string)($a['name'] ?? $a['id'] ?? ''); } catch (ZernioException $e) {} }
        foreach (ad_gallery_fetch($z, array_filter(['platform' => $q['pf'], 'adAccountId' => count($q['acc']) === 1 ? $q['acc'][0] : '', 'fromDate' => $from, 'toDate' => $to]), $more, $late) as $a) {
            $r = ad_gallery_row($a); if ($ok !== null && !in_array($r['acc'], $ok, true) || $q['acc'] && !in_array($r['acc'], $q['acc'], true) || $q['pf'] !== '' && $r['pf'] !== $q['pf']) continue;
            $rows[] = $r;
        }
    } catch (ZernioException $e) { $err = ads_err($e); }
    $grp = in_array($_GET['grp'] ?? '', ['img', 'text'], true) ? (string)$_GET['grp'] : ''; $wst = []; foreach (adw_waste($rows) as $i => $w) { $rows[$i]['w'] = $w; $wst[$rows[$i]['cur']] = ($wst[$rows[$i]['cur']] ?? 0) + $rows[$i]['spend']; } arsort($wst); $wN = count(array_filter($rows, function ($r) { return isset($r['w']); }));
    $n = ['' => count($rows)]; foreach ($rows as $r) $n[$r['st']] = ($n[$r['st']] ?? 0) + 1;
    $st = is_string($_GET['st'] ?? null) && in_array($_GET['st'], array_merge($sts, ['waste']), true) ? $_GET['st'] : ''; if ($st === 'waste') { $grp = ''; $rows = array_values(array_filter($rows, function ($r) { return isset($r['w']); })); } elseif ($st !== '') $rows = array_values(array_filter($rows, function ($r) use ($st) { return $r['st'] === $st; }));
    if ($grp !== '') $rows = adw_group($rows, $grp);
    $curN = array_count_values(array_column($rows, 'cur')); // المبالغ بعملات مختلفة لا تُقارن: كل عملة وحدها
    usort($rows, function ($x, $y) use ($sort, $curN) { if ($sort === 'spend' && $x['cur'] !== $y['cur']) return [$curN[$y['cur']], $y['cur']] <=> [$curN[$x['cur']], $x['cur']]; if ($sort === 'ctr' && ($x['imp'] >= 1000) !== ($y['imp'] >= 1000)) return $y['imp'] >= 1000 ? 1 : -1; if ($sort === 'res' && $x['kind'] !== $y['kind']) return $x['kind'] === 'conversions' ? -1 : 1; /* تحويل واحد لا يُقارن بتفاعل */ return [$y[$sort], $y['spend']] <=> [$x[$sort], $x['spend']]; });
    $pp = 48; $pages = max(1, (int)ceil(count($rows) / $pp)); $pg = min(max(1, (int)(is_scalar($_GET['pg'] ?? 1) ? $_GET['pg'] ?? 1 : 1)), $pages); $show = array_slice($rows, ($pg - 1) * $pp, $pp);
    $base = ['view' => 'ads', 'r' => $q['r'], 'pf' => $q['pf'], 'acc' => implode(',', $q['acc']), 'st' => $st, 'by' => $sort === 'spend' ? '' : $sort, 'grp' => $grp]; $u = function (array $x) use ($base) { return url('ad_builder', array_filter($x + $base, 'strlen')); };
    render(t('معرض الإعلانات'), 'ads', function () use ($grp, $wst, $wN, $err, $rows, $show, $more, $n, $st, $sts, $sort, $sorts, $q, $from, $to, $u, $adAcc, $pages, $pg, $base, $late) { ?>
    <div class="space-y-5">
      <?php if ($err) error_box($err); ?>
      <div class="ui-head"><p class="!mt-0"><?= e(t('كل إعلان بصورته ونصه وأرقامه، لتعرف أي تصميم يعمل.')) ?></p><div class="flex flex-wrap gap-2"><button type="button" data-cp-toggle class="btn-ghost cp-inline"><?= ui_icon('spark', 'w-4 h-4') ?><?= e(t('المساعد الذكي')) ?></button><a class="btn-ghost" href="<?= e($u(['view' => '', 'by' => '', 'st' => ''])) ?>"><?= ui_icon('megaphone', 'w-4 h-4') ?><?= e(t('عرض الحملات')) ?></a></div></div>
      <div class="card px-3 py-2 flex flex-wrap items-center gap-2">
        <div class="tb p-0.5 gap-0.5 ads-rng"><?php foreach (ads_date_presets() as $k => $v): ?><a href="<?= e($u(['r' => (string)$k])) ?>"<?= (string)$k === $q['r'] ? ' aria-current="true"' : '' ?> class="h-8 px-3 rounded-lg text-xs flex items-center whitespace-nowrap <?= (string)$k === $q['r'] ? 'bg-white shadow-sm text-ink-900 font-medium' : 'text-ink-600 hover:bg-ink-100' ?>"><?= e($v) ?></a><?php endforeach; ?></div>
        <?= ads_range_form(['p' => 'ad_builder'] + $base, $q['r'], $from, $to) ?>
        <form method="get" class="flex flex-wrap gap-2 ms-auto"><?php foreach (['p' => 'ad_builder'] + array_diff_key($base, ['acc' => 1, 'by' => 1]) as $k => $v) if ($v !== ''): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endif; ?>
          <?php if (count($adAcc) > 1): ?><select name="acc" class="input !mt-0 !py-1.5 !w-auto max-w-[14rem] text-sm" aria-label="<?= e(t('حساب الإعلانات')) ?>" onchange="this.form.submit()"><option value=""><?= e(t('كل الحسابات')) ?></option><?php if (count($q['acc']) > 1): ?><option value="<?= e($base['acc']) ?>" selected><?= e(t('%s حساب', count($q['acc']))) ?></option><?php endif; foreach ($adAcc as $k => $v): ?><option value="<?= e((string)$k) ?>"<?= $q['acc'] === [(string)$k] ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select><?php elseif ($base['acc'] !== ''): ?><input type="hidden" name="acc" value="<?= e($base['acc']) ?>"><?php endif; ?>
          <select name="by" class="input !mt-0 !py-1.5 !w-auto text-sm" aria-label="<?= e(t('الترتيب')) ?>" onchange="this.form.submit()"><?php foreach ($sorts as $k => $v): ?><option value="<?= e($k) ?>"<?= $k === $sort ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select><noscript><button class="btn-ghost text-sm"><?= e(t('عرض')) ?></button></noscript></form>
      </div>
      <nav class="ui-tabs" aria-label="<?= e(t('حالة الإعلان')) ?>"><?php foreach (array_merge([''], $sts) as $k): if ($k !== '' && $k !== $st && empty($n[$k])) continue; ?><a href="<?= e($u(['st' => $k])) ?>"<?= $k === $st ? ' aria-current="page"' : '' ?>><?= $k === '' ? e(t('كل الإعلانات')) : e(strip_tags(html_entity_decode(ads_status_badge($k)))) ?> <span class="text-ink-500 tabular-nums"><?= (int)($n[$k] ?? 0) ?></span></a><?php endforeach; if ($wN || $st === 'waste'): ?><a href="<?= e($u(['st' => 'waste', 'grp' => ''])) ?>"<?= $st === 'waste' ? ' aria-current="page"' : '' ?>><?= e(t('إنفاق بلا نتيجة')) ?> <span class="text-ink-500 tabular-nums"><?= (int)$wN ?></span></a><?php endif; ?></nav>
      <div class="tb p-0.5 gap-0.5 ads-rng w-max max-w-full !mt-3" role="group" aria-label="<?= e(t('طريقة العرض')) ?>"><?php foreach (['' => t('كل إعلان'), 'img' => t('حسب الصورة'), 'text' => t('حسب النص')] as $k => $v): ?><a href="<?= e($u(['grp' => $k] + ($k !== '' && $st === 'waste' ? ['st' => ''] : []))) ?>"<?= $k === $grp ? ' aria-current="true"' : '' ?> class="h-8 px-3 rounded-lg text-xs flex items-center whitespace-nowrap <?= $k === $grp ? 'bg-white shadow-sm text-ink-900 font-medium' : 'text-ink-600 hover:bg-ink-100' ?>"><?= e($v) ?></a><?php endforeach; ?></div>
      <?php if ($st === 'waste' && $wst): ?><p class="adw-waste" role="status"><?= ui_icon('money', 'w-5 h-5') ?><span><b><?php foreach (array_keys($wst) as $i => $cu): ?><?= $i ? ' + ' : '' ?><bdi dir="ltr"><?= e(ads_money($wst[$cu], (string)$cu ?: null)) ?></bdi><?php endforeach; ?></b> <?= e(t('أُنفقت في هذه الفترة على إعلانات بلا نتيجة. لا يعني هذا دائمًا أن الإعلان سيئ: تأكد من التتبع قبل إيقافه.')) ?></span></p><?php endif; ?>
      <?php if ($grp !== ''): ?><p class="text-xs text-ink-500 !mt-2"><?= e($grp === 'img' ? t('جُمعت الإعلانات التي تستعمل الصورة أو الفيديو نفسه في المنصة نفسها.') : t('جُمعت الإعلانات التي تستعمل النص نفسه في المنصة نفسها.')) ?></p><?php endif; ?>
      <p class="text-xs text-ink-500 !mt-2"><?= e(ads_period_text($from, $to)) ?><?php if ($more): ?> · <?= e(t('لديك أكثر من 1,500 إعلان، والترتيب داخل ما عُرض فقط. اختر حسابًا أو فترة أقصر.')) ?><?php endif; ?><?php if ($sort === 'ctr'): ?> · <?= e(t('الإعلانات الأقل من 1,000 ظهور في الآخر، فنسبتها لا يُعتمد عليها.')) ?><?php endif; ?></p>
      <?php if ($late): ?><p class="text-sm rounded-xl border border-amber-200 bg-amber-50 text-amber-900 px-4 py-2.5" role="status"><?= e(t('أرقام الأيام الأقدم ما زالت تصل من المنصة. أعد فتح الصفحة لاحقًا.')) ?></p><?php endif; ?>
      <?php if (!$rows && !$err): ?><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('image', 'w-7 h-7') ?></div><h3><?= e($st !== '' ? t('لا توجد إعلانات بهذه الحالة') : t('لا توجد إعلانات في هذه الفترة')) ?></h3><p><?= e(t('جرّب فترة أطول أو حسابًا آخر.')) ?></p></div><?php endif; ?>
      <div class="adg"><?php foreach ($show as $r): $h = $grp !== '' || $r['cid'] === '' ? '' : url('ad_campaign', ['id' => $r['cid'], 'pf' => $r['pf'], 'r' => $q['r'], 'ret' => $u(['pg' => $pg > 1 ? (string)$pg : ''])]); $nm = $grp !== '' ? ads_count($r['n']) : ($r['name'] !== '' ? $r['name'] : t('إعلان بلا اسم')); ?>
        <article class="card adg-c"><div class="adg-i"><?= ui_icon($r['video'] ? 'film' : 'image', 'w-8 h-8') ?><?php if ($r['img'] !== ''): ?><img src="<?= e($r['img']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()"><?php endif; ?><span class="adg-pf"><?= platform_icon($r['pf'], 'w-4 h-4') ?><span class="sr-only"><?= e(ads_platform_label($r['pf'])) ?></span></span><?php if ($r['video'] || $r['cards'] > 1): ?><span class="adg-k"><?= e($r['video'] ? t('فيديو') : t('%s بطاقات', $r['cards'])) ?></span><?php endif; ?></div>
          <div class="adg-b"><div class="flex items-start gap-2"><h3 dir="auto" class="min-w-0 flex-1"><?php if ($h !== ''): ?><a href="<?= e($h) ?>"><?= e($nm) ?></a><?php else: ?><?= e($nm) ?><?php endif; ?></h3><?= $grp === '' ? ads_status_badge($r['st']) : '' ?></div>
            <?php if ($grp === '' && !empty($r['w'])): ?><p class="adw-s l1"><?= ui_icon('alert', 'w-4 h-4') ?><span><?= e($r['w']) ?></span></p><?php endif; ?>
            <?php if ($r['head'] !== '' || $r['body'] !== ''): ?><p dir="auto" class="adg-t"><?= $r['head'] !== '' ? '<b>' . e($r['head']) . '</b> ' : '' ?><?= e(mb_substr($r['body'], 0, 220)) ?></p><?php endif; ?>
            <dl><div><dt><?= e(t('الإنفاق')) ?></dt><dd dir="ltr"><?= e(ads_money($r['spend'], $r['cur'] ?: null)) ?></dd></div><div><dt><?= e($r['kind'] === 'engagement' ? t('التفاعلات') : t('التحويلات')) ?></dt><dd><?= e(ads_num($r['res'])) ?></dd></div><div><dt><?= e(t('نسبة النقر')) ?></dt><dd dir="ltr"><?= $r['imp'] ? e(number_format($r['ctr'], 2)) . '%' : '-' ?></dd></div><div><dt><?= e($r['kind'] === 'engagement' ? t('تكلفة التفاعل') : t('تكلفة التحويل')) ?></dt><dd dir="ltr"><?= $r['res'] > 0 ? e(ads_money($r['cpr'], $r['cur'] ?: null)) : '-' ?></dd></div></dl>
            <?php if ($grp !== ''): ?><small class="block text-ink-500"><?php foreach (array_slice($r['cs'], 0, 3) as $x): ?><a class="link block truncate py-1" dir="auto" href="<?= e(url('ad_campaign', ['id' => $x[0], 'pf' => $x[1], 'r' => $q['r'], 'ret' => $u([])])) ?>"><?= e($x[2]) ?></a><?php endforeach; if (count($r['cs']) > 3) echo e(t('و%s غيرها', count($r['cs']) - 3)); ?></small><?php elseif ($r['cn'] !== '' && $r['cn'] !== $r['name']): ?><small dir="auto" class="block truncate text-ink-500"><?= e($r['cn']) ?></small><?php endif; ?></div></article>
      <?php endforeach; ?></div>
      <?php if ($pages > 1): ?><nav class="ads-pg" aria-label="<?= e(t('صفحات الإعلانات')) ?>"><?php for ($i = 1; $i <= $pages; $i++): ?><?= $i === $pg ? '<b aria-current="page">' . $i . '</b>' : '<a href="' . e($u(['pg' => (string)$i])) . '" aria-label="' . e(t('صفحة %s', $i)) . '">' . $i . '</a>' ?><?php endfor; ?></nav><?php endif; ?>
    </div>
    <?php }, ['full' => true]);
}
