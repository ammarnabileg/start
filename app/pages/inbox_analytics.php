<?php
/** تحليلات الرسائل: تُعرض داخل صفحة التحليلات (تبويب الرسائل). التصدير وحده يخرج من هنا مباشرة */
$inline = !empty($GLOBALS['AN_INLINE']);
$csv = !empty($_GET['csv']);
$pick = array_filter(array_intersect_key($_GET, ['d' => 1, 'from' => 1, 'to' => 1, 'pl' => 1]), 'is_string');
if (!$inline && !$csv && empty($_GET['embed']) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') redirect(url('analytics', ['tab' => 'messages'] + $pick));

$err = null;
$z = zernio_or_null($err);
$per = $inline && !empty($GLOBALS['AN_PER']) ? $GLOBALS['AN_PER'] : an_period($pick);
$tz = new DateTimeZone(site_timezone());
$fromTs = (new DateTime($per['from'] . ' 00:00:00', $tz))->getTimestamp();
$toTs = (new DateTime($per['to'] . ' 23:59:59', $tz))->getTimestamp();
$dates = an_date_list($per['from'], $per['to']);
$allowed = acc_allowed();

$res = []; $errs = []; $prevVol = null;
$fxd = getenv('UI_FIXTURES'); $fx = $fxd && is_file($fxd . '/inbox_analytics.json') ? json_decode((string)file_get_contents($fxd . '/inbox_analytics.json'), true) : null;

// المنصات المربوطة التي فيها رسائل فقط
$platforms = [];
if ($z) { [$accs] = an_try(function () use ($z) { return acc_filter(an_accounts($z)); }); foreach ((array)$accs as $a) { $p = (string)($a['platform'] ?? ''); if (in_array($p, ['facebook', 'instagram', 'whatsapp', 'twitter', 'telegram', 'reddit', 'bluesky', 'sms'], true)) $platforms[$p] = $p; } $platforms = array_values($platforms); }
$plat = is_string($_GET['pl'] ?? null) && in_array($_GET['pl'], $platforms, true) ? $_GET['pl'] : '';

$q = ['fromDate' => $per['from'], 'toDate' => $per['to'], 'profileId' => $z ? zernio_profile() : null, 'platform' => $plat ?: null];
$prevQ = ['fromDate' => $per['pfrom'], 'toDate' => $per['pto']] + $q;
// عضو مقيّد بحسابات: المصدر يعطي أرقام الشركة مجمّعة، فلا يرى إلا صفوف حساباته
$parts = $csv ? ($allowed === null ? ['volume'] : []) : ($allowed === null ? ['volume', 'response-time', 'source-breakdown', 'top-accounts', 'heatmap'] : ['top-accounts']);
$TOP = $allowed === null ? 10 : 100;
if ($fx) {
    foreach (['volume', 'response-time', 'source-breakdown', 'top-accounts', 'heatmap'] as $w) { $res[$w] = $fx[$w] ?? null; $errs[$w] = null; }
    $prevVol = $fx['prev'] ?? null;
} elseif ($z) {
    $pq = function ($w) use ($q, $TOP) { return $w === 'top-accounts' ? $q + ['limit' => $TOP] : $q; };
    $reqs = array_map(function ($w) use ($pq) { return ['/v1/analytics/inbox/' . $w, $pq($w)]; }, $parts);
    if (!$csv && $allowed === null) $reqs[] = ['/v1/analytics/inbox/volume', $prevQ];
    if (!$csv && can('inbox.reply')) $reqs[] = ['/v1/inbox/conversations', ['limit' => 100, 'profileId' => zernio_profile(), 'platform' => $plat ?: null]];
    try { $z->prefetch($reqs); } catch (Throwable $e) {} // معًا بدل واحد بعد الآخر
    foreach ($parts as $w) [$res[$w], $errs[$w]] = an_try(function () use ($z, $w, $pq) { return an_inbox($z, $w, $pq($w)); });
    if (!$csv && $allowed === null) [$prevVol] = an_try(function () use ($z, $prevQ) { return an_inbox($z, 'volume', $prevQ); });
}
if ($allowed !== null && !empty($res['top-accounts']['accounts'])) $res['top-accounts']['accounts'] = array_values(array_filter($res['top-accounts']['accounts'], function ($a) { return acc_ok((string)($a['accountId'] ?? $a['_id'] ?? $a['id'] ?? '')); }));

$byDate = []; foreach ($res['volume']['timeseries'] ?? [] as $r) $byDate[substr((string)($r['date'] ?? ''), 0, 10)] = $r;
$prevBy = []; foreach ($prevVol['timeseries'] ?? [] as $r) $prevBy[substr((string)($r['date'] ?? ''), 0, 10)] = $r;

// ملف CSV بالأيام: كل أيام الفترة، حتى التي بلا رسائل
if ($csv) {
    if ($allowed !== null || !$z && !$fx || !empty($errs['volume'])) { flash('error', $allowed !== null ? t('التصدير يشمل أرقام الشركة كلها، وهو متاح لمن يرى كل الحسابات.') : ($errs['volume'] ?? $err ?? t('تعذّر تحميل البيانات.'))); redirect(url('analytics', ['tab' => 'messages'] + $pick)); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="messages-' . $per['from'] . '_' . $per['to'] . ($plat !== '' ? '-' . $plat : '') . '.csv"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, csv_safe([t('التاريخ'), t('رسائل وصلت'), t('رسائل اتبعتت'), t('اتقرت'), t('فشلت')]));
    foreach ($dates as $d) fputcsv($o, [$d, (int)($byDate[$d]['received'] ?? 0), (int)($byDate[$d]['sent'] ?? 0), (int)($byDate[$d]['read'] ?? 0), (int)($byDate[$d]['failed'] ?? 0)]);
    exit;
}

// ---- الفريق وخدمة العملاء: من عنده صلاحية الرسائل فقط يرى الأسماء ونصوص العملاء
$TM = null;
if (can('inbox.reply') || can('inbox.manage')) {
    $TM = ['team' => ia2_member_replies($fromTs, $toTs), 'sample' => ['byUser' => [], 'samples' => 0, 'within1h' => 0], 'convs' => 0, 'timed' => 0, 'words' => [], 'ads' => [], 'err' => null, 'plat' => $plat];
    if ($z) {
        [$cl, $TM['err']] = an_try(function () use ($z, $plat) { return $z->conversations(['limit' => 100, 'profileId' => zernio_profile(), 'platform' => $plat ?: null]); });
        $convs = array_values(array_filter($cl['data'] ?? [], function ($c) { return !empty($c['id']) && !empty($c['accountId']) && acc_ok((string)$c['accountId']); }));
        $byId = array_column($convs, null, 'id');
        $TM['ads'] = ia2_ad_conversations($convs, $fromTs, $toTs);
        // العينة: أحدث محادثات ردّ عليها الفريق، ثم تُكمَّل بأحدث محادثات الفترة (للكلمات)
        $sel = [];
        foreach ($TM['team']['recent'] as $r) { if (count($sel) >= IA2_SAMPLE) break; if (isset($byId[$r['conv_id']])) $sel[$r['conv_id']] = 1; }
        $timed = $sel;
        foreach ($convs as $c) { if (count($sel) >= IA2_SAMPLE) break; $u = ia2_ts($c['updatedTime'] ?? null); if ($u === null || $u >= $fromTs) $sel[(string)$c['id']] = 1; }
        try { $z->prefetch(array_map(function ($id) use ($byId) { return ['/v1/inbox/conversations/' . rawurlencode((string)$id) . '/messages', Zernio::messagesQuery((string)$byId[$id]['accountId'])]; }, array_keys($sel))); } catch (Throwable $e) {}
        $msgsBy = []; $texts = [];
        foreach ($sel as $cid => $_) {
            [$mr, $me] = an_try(function () use ($z, $cid, $byId) { return $z->messages((string)$cid, (string)$byId[$cid]['accountId']); });
            $ms = $mr['messages'] ?? ($mr['data'] ?? null);
            if (!is_array($ms)) { $TM['err'] = $TM['err'] ?: $me; continue; }
            $TM['convs']++; if (isset($timed[$cid])) { $msgsBy[$cid] = $ms; $TM['timed']++; }
            foreach ($ms as $m) {
                $ts = ia2_ts($m['createdAt'] ?? null);
                if (($m['direction'] ?? '') === 'incoming' && is_string($m['message'] ?? null) && $m['message'] !== '' && $ts !== null && $ts >= $fromTs && $ts <= $toTs) $texts[] = $m['message'];
            }
        }
        $TM['sample'] = ia2_response_sample($TM['team']['recent'], $msgsBy);
        $TM['words'] = ia2_top_words($texts, 20);
    }
}

$__sec = function () use ($z, $fx, $inline, $res, $errs, $per, $plat, $platforms, $allowed, $dates, $byDate, $prevBy, $prevVol, $TM, $TOP) {
    if (!$z && !$fx) { no_api_box(); return; }
    $keep = $per['custom'] ? ['from' => $per['from'], 'to' => $per['to']] : ['d' => $per['days']];
    $vol = $res['volume'] ?? null; $sum = (array)($vol['summary'] ?? []);
    $none = function (string $title, string $text = '', string $icon = 'chat') { return '<div class="ds-state !border-0 !py-6"><div class="ds-state-ico">' . ui_icon($icon, 'w-6 h-6') . '</div><div class="ds-state-title !text-sm">' . e($title) . '</div>' . ($text !== '' ? '<div class="ds-state-text">' . e($text) . '</div>' : '') . '</div>'; };
    $kpi = function (string $label, string $val, string $sub = '', bool $bad = false) { return '<div class="ui-kpi"><span>' . e($label) . '</span><b' . ($bad ? ' style="color:rgb(var(--red-600))"' : '') . '>' . e($val) . '</b>' . $sub . '</div>'; };
    // الخطأ نفسه من كل الأقسام (مثل إضافة غير مفعّلة): إشعار واحد بدل خمسة
    $uniq = array_unique(array_filter($errs)); $same = count($uniq) === 1 && count(array_filter($errs)) === count($errs);
    ?>
    <div class="space-y-5">
      <form method="get" class="card p-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="p" value="analytics"><input type="hidden" name="tab" value="messages">
        <?php foreach ($keep as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string)$v) ?>"><?php endforeach; ?>
        <div class="min-w-[10rem]">
          <label class="label" for="ia-pl"><?= e(t('المنصة')) ?></label>
          <select name="pl" id="ia-pl" class="input">
            <option value=""><?= e(t('كل المنصات')) ?></option>
            <?php foreach ($platforms as $p): ?><option value="<?= e($p) ?>" <?= $plat === $p ? 'selected' : '' ?>><?= e(platform_label($p)) ?></option><?php endforeach; ?>
          </select>
        </div>
        <button class="btn-primary"><?= e(t('عرض')) ?></button>
        <p class="text-xs text-ink-500 self-center"><?= e(t('من %s إلى %s', day_txt($per['from']), day_txt($per['to']))) ?></p>
        <?php if ($byDate && $allowed === null): ?><a class="btn-ghost ms-auto" href="<?= e(url('inbox_analytics', ['csv' => 1] + $keep + array_filter(['pl' => $plat]))) ?>" download><?= e(t('نزّل CSV')) ?></a><?php endif; ?>
      </form>
      <?php if ($allowed !== null): ?><?= an_notice(t('تظهر أرقام الحسابات المتاحة لك فقط. الأرقام المجمّعة للشركة متاحة لمن يرى كل الحسابات.')) ?><?php endif; ?>
      <?php if ($same): ?>
        <div role="alert"><?= an_notice(reset($uniq)) ?><a class="btn-ghost !py-1.5 !text-xs mt-2 inline-flex" href="<?= e(url('analytics', ['tab' => 'messages'] + $keep + array_filter(['pl' => $plat]))) ?>"><?= e(t('إعادة المحاولة')) ?></a></div>
      <?php elseif ($allowed === null):
      // المقارنة من أيام مكتملة: اليوم الجاري ناقص فلا يُقارن بيوم كامل
      $cmp = $per['cmp'];
      $rng = function (array $by, string $k, string $a, string $b) { $s = 0; foreach ($by as $d => $r) if ($d >= $a && $d <= $b) $s += (float)($r[$k] ?? 0); return $s; };
      $pair = function (string $k) use ($cmp, $rng, $byDate, $prevBy, $prevVol, $sum) {
          if (!$cmp || !$prevVol) return null;
          if ($k === 'uniqueConversations') return $cmp['partial'] ? null : [(float)($sum[$k] ?? 0), (float)($prevVol['summary'][$k] ?? 0)]; // عدد فريد لا يُجمع بالأيام
          return [$rng($byDate, $k, $cmp['from'], $cmp['to']), $rng($prevBy, $k, $cmp['pfrom'], $cmp['pto'])];
      };
      // ---- ملاحظات من الأرقام: بعيّنة كافية فقط
      $ins = [];
      $rc = (int)($sum['received'] ?? 0); $sent = (int)($sum['sent'] ?? 0); $fail = (int)($sum['failed'] ?? 0);
      if (($pr = $pair('received')) && $pr[1] >= 10) { $ch = ($pr[0] - $pr[1]) / $pr[1] * 100; if (abs($ch) >= 10) $ins[] = ['chart', $ch > 0 ? t('الرسائل الواردة زادت %s%% عن الفترة السابقة.', round($ch)) : t('الرسائل الواردة قلّت %s%% عن الفترة السابقة.', round(abs($ch)))]; }
      if ($sent + $fail >= 20 && $fail / ($sent + $fail) >= 0.03) $ins[] = ['alert', t('فشل إرسال %s%% من الرسائل (%s رسالة). راجع ربط الحسابات وقواعد الإرسال، مثل نافذة 24 ساعة في واتساب.', round($fail / ($sent + $fail) * 100), $fail)];
      if ($rc >= 20 && $sent < $rc * 0.5) $ins[] = ['chat', t('الرسائل المرسلة أقل من نصف الواردة. قد تكون هناك محادثات تنتظر ردًا.')];
      $grid = array_fill(0, 7, array_fill(0, 24, 0)); $hm = 0; $bd = 0; $bh = 0; $tot = 0; $dayTot = array_fill(0, 7, 0);
      foreach ($res['heatmap']['buckets'] ?? [] as $b) { // dow: 1 = الاثنين ... 7 = الأحد (الساعة UTC)
          $v = (int)($b['received'] ?? 0); [$d, $h] = an_local_slot(((int)($b['dow'] ?? 1)) - 1, (int)($b['hour'] ?? 0));
          $grid[$d][$h] += $v; $dayTot[$d] += $v; $tot += $v; if ($grid[$d][$h] > $hm) { $hm = $grid[$d][$h]; $bd = $d; $bh = $h; }
      }
      $dn = an_day_names();
      if ($tot >= 20 && $hm >= 3) $ins[] = ['clock', t('أكثر وقت تصل فيه الرسائل: %s الساعة %s. وأكثر يوم: %s. احرص على وجود من يرد في هذا الوقت.', $dn[$bd], an_hour_label($bh), $dn[(int)array_search(max($dayTot), $dayTot, true)])];
      ?>
      <?php if ($ins): ?>
      <section class="card p-5" aria-labelledby="ia-ins">
        <h2 id="ia-ins" class="font-bold text-ink-900 mb-3"><?= e(t('أهم الملاحظات')) ?></h2>
        <ul class="space-y-2">
          <?php foreach ($ins as $i): ?><li class="flex gap-3 text-sm text-ink-800"><span class="shrink-0 text-brand-700"><?= ui_icon($i[0], 'w-5 h-5') ?></span><span><?= e($i[1]) ?></span></li><?php endforeach; ?>
        </ul>
      </section>
      <?php endif; ?>

      <!-- حجم الرسائل -->
      <section aria-labelledby="ia-vol">
        <h2 id="ia-vol" class="font-bold text-ink-900 mb-3"><?= e(t('حجم الرسائل')) ?></h2>
        <?php if ($errs['volume']): ?><?= an_notice($errs['volume']) ?>
        <?php else: ?>
          <div class="ui-kpis" style="grid-template-columns:repeat(auto-fit,minmax(9rem,1fr))">
            <?php foreach (['received' => t('رسائل وصلت'), 'sent' => t('رسائل اتبعتت'), 'read' => t('اتقرت'), 'failed' => t('فشلت'), 'uniqueConversations' => t('محادثات')] as $k => $label): $pp = $pair($k); ?>
              <?= $kpi($label, an_num($sum[$k] ?? 0), $pp && ($pp[0] || $pp[1]) ? '<div class="mt-0.5">' . an_delta($pp[0], $pp[1], false, $k === 'failed') . '</div>' : ($k === 'uniqueConversations' && !$pp && $prevVol && $cmp ? '<div class="mt-0.5 text-xs text-ink-500">' . e(t('المقارنة غير متاحة حتى يكتمل اليوم')) . '</div>' : ''), $k === 'failed' && !empty($sum[$k])) ?>
            <?php endforeach; ?>
          </div>
          <?php if ($prevVol && $cmp): ?><p class="text-xs text-ink-500 mb-3"><?= e(t('المقارنة: %s إلى %s مع %s إلى %s.', day_txt($cmp['from']), day_txt($cmp['to']), day_txt($cmp['pfrom']), day_txt($cmp['pto']))) ?><?= $cmp['partial'] ? ' ' . e(t('اليوم الجاري غير محسوب في النسبة.')) : '' ?></p><?php endif; ?>
          <div class="card p-5">
          <?php if (!$rc && !$sent && !$byDate): ?><?= $none(t('مفيش رسائل في الفترة دي.'), t('جرّب فترة أطول أو منصة أخرى.')) ?>
          <?php else:
            $lab = []; $rv = []; $sv = []; $bars = [];
            foreach ($dates as $d) { $l = substr($d, 8, 2) . '/' . substr($d, 5, 2); $a = (int)($byDate[$d]['received'] ?? 0); $b = (int)($byDate[$d]['sent'] ?? 0); $lab[] = $l; $rv[] = $a; $sv[] = $b; $bars[] = [$l, $a + $b, $l . ' - ' . t('وصل %s · اتبعت %s', $a, $b)]; }
            ?>
            <p class="text-xs text-ink-500 mb-2"><?= e(t('الرسائل يوم بيوم')) ?></p>
            <div id="ia-chart" class="h-64" data-cfg="<?= e(json_encode(['labels' => $lab, 'rv' => $rv, 'sv' => $sv, 'rl' => t('وصلت'), 'sl' => t('اتبعتت'), 'aria' => t('الرسائل يوم بيوم')], JSON_UNESCAPED_UNICODE)) ?>"><?= an_bars($bars, 'bg-cyan-500') ?></div>
            <?php if (!$inline): // داخل التحليلات الملفان محمّلان مع الصفحة ?><script src="assets/charts.js?v=<?= asset_v('assets/charts.js') ?>"></script><?php endif; ?>
            <script<?= csp_nz() ?>>
            (function () {
              var go = function () {
                var el = document.getElementById('ia-chart'); if (!el || !window.AnCharts) return;
                var c = JSON.parse(el.dataset.cfg), old = el.innerHTML; el.innerHTML = '';
                try { AnCharts.line(el, { labels: c.labels, height: 256, aria: c.aria, series: [
                  { key: 'rv', label: c.rl, color: 'rgb(var(--cyan-500))', values: c.rv },
                  { key: 'sv', label: c.sl, color: 'rgb(var(--brand-600))', values: c.sv }
                ] }); } catch (e) { el.innerHTML = old; } // فشل الرسم: تبقى الأعمدة البسيطة
              };
              window.AnCharts ? go() : window.addEventListener('load', go);
            })();
            </script>
            <?php if (count($vol['byPlatform'] ?? []) > 1): $mx = 0; foreach ($vol['byPlatform'] as $b) $mx = max($mx, ($b['received'] ?? 0) + ($b['sent'] ?? 0)); ?>
              <h3 class="text-sm font-semibold text-ink-900 mt-5 mb-2"><?= e(t('حسب المنصة')) ?></h3>
              <div class="space-y-2">
                <?php foreach ($vol['byPlatform'] as $b): $tt = ($b['received'] ?? 0) + ($b['sent'] ?? 0); ?>
                  <div><div class="flex justify-between text-sm mb-1"><span class="text-ink-800"><?= e(platform_label($b['platform'] ?? '')) ?></span><span class="text-xs text-ink-500"><?= e(t('وصل %s · اتبعت %s', an_num($b['received'] ?? 0), an_num($b['sent'] ?? 0))) ?></span></div><?= an_hbar($tt, $mx, 'bg-cyan-500') ?></div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          <?php endif; ?>
          </div>
        <?php endif; ?>
      </section>

      <div class="grid lg:grid-cols-2 gap-5">
        <!-- سرعة الرد -->
        <section class="card p-5" aria-labelledby="ia-rt">
          <h2 id="ia-rt" class="font-bold text-ink-900 mb-3"><?= e(t('سرعة الرد')) ?></h2>
          <?php $rs = $res['response-time']['summary'] ?? []; $hist = $res['response-time']['histogram'] ?? [];
          if ($errs['response-time']): ?><?= an_notice($errs['response-time']) ?>
          <?php elseif (empty($rs['sampleSize'])): ?><?= $none(t('مفيش ردود في الفترة دي نحسب منها سرعة الرد.'), '', 'clock') ?>
          <?php else: $hr = ia2_within_hour_from_histogram($hist); ?>
            <div class="ui-kpis" style="grid-template-columns:repeat(2,minmax(0,1fr))">
              <?= $kpi(t('الرد المعتاد'), an_duration($rs['medianSeconds'] ?? null)) ?>
              <?= $kpi(t('خلال ساعة'), $hr ? round($hr['pct']) . '%' : '-') ?>
              <?= $kpi(t('أسرع رد'), an_duration($rs['fastestSeconds'] ?? null)) ?>
              <?= $kpi(t('أبطأ رد'), an_duration($rs['slowestSeconds'] ?? null)) ?>
            </div>
            <p class="text-xs text-ink-500 mb-3"><?= e(t('محسوب من %s رد.', an_num($rs['sampleSize']))) ?><?= isset($rs['p90Seconds']) ? ' ' . e(t('9 من كل 10 ردود كانت خلال %s.', an_duration($rs['p90Seconds']))) : '' ?><?= $rs['sampleSize'] < 10 ? ' ' . e(t('العيّنة صغيرة، فالأرقام تقريبية.')) : '' ?></p>
            <?php $mx = 0; foreach ($hist as $h) $mx = max($mx, (int)($h['count'] ?? 0)); ?>
            <div class="space-y-2">
              <?php foreach ($hist as $h): ?>
                <div class="flex items-center gap-3 text-sm">
                  <span class="w-28 shrink-0 text-ink-600 text-xs"><?= e(ia2_bucket_label($h)) ?></span>
                  <div class="flex-1"><?= an_hbar((float)($h['count'] ?? 0), $mx, 'bg-lime-500') ?></div>
                  <span class="w-10 text-end text-xs text-ink-600 tabular-nums"><?= (int)($h['count'] ?? 0) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>

        <!-- المصادر -->
        <section class="card p-5" aria-labelledby="ia-src">
          <h2 id="ia-src" class="font-bold text-ink-900 mb-1"><?= e(t('مصادر الرسائل')) ?></h2>
          <p class="text-xs text-ink-500 mb-3"><?= e(t('مين اللي بدأ الرسالة: عميل، فريقك من البرنامج، أو تلقائي.')) ?></p>
          <?php
          $srcNames = ['contact' => t('من العملاء'), 'api' => t('من البرنامج / API'), 'dashboard' => t('من لوحة التكامل'), 'automation' => t('ردود تلقائية'), 'broadcast' => t('رسائل جماعية'), 'sequence' => t('رسائل متتابعة')];
          // «recipient» إشعارات قراءة وليست رسائل
          $srcs = array_values(array_filter($res['source-breakdown']['sources'] ?? [], function ($s) { return ($s['received'] ?? 0) + ($s['sent'] ?? 0) > 0; }));
          usort($srcs, function ($a, $b) { return (($b['received'] ?? 0) + ($b['sent'] ?? 0)) <=> (($a['received'] ?? 0) + ($a['sent'] ?? 0)); });
          if ($errs['source-breakdown']): ?><?= an_notice($errs['source-breakdown']) ?>
          <?php elseif (!$srcs): ?><?= $none(t('مفيش بيانات في الفترة دي.')) ?>
          <?php else: $mx = 0; $all = 0; foreach ($srcs as $s) { $v = ($s['received'] ?? 0) + ($s['sent'] ?? 0); $mx = max($mx, $v); $all += $v; } ?>
            <div class="space-y-3">
              <?php foreach ($srcs as $s): $tt = ($s['received'] ?? 0) + ($s['sent'] ?? 0); ?>
                <div><div class="flex justify-between text-sm mb-1"><span class="text-ink-800"><?= e($srcNames[$s['source'] ?? ''] ?? t('مصدر آخر')) ?></span><span class="text-xs text-ink-500"><?= e(t('%s رسالة', an_num($tt))) ?> · <?= round($tt / $all * 100) ?>%</span></div><?= an_hbar($tt, $mx, 'bg-brand-500') ?></div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>
      </div>
      <?php endif; ?>

      <?php if (!$same): $rows = $res['top-accounts']['accounts'] ?? []; ?>
      <!-- أكثر الحسابات -->
      <section class="card p-5" aria-labelledby="ia-acc">
        <h2 id="ia-acc" class="font-bold text-ink-900 mb-3"><?= e(t('أكتر الحسابات نشاطاً')) ?></h2>
        <?php if ($errs['top-accounts'] ?? null): ?><?= an_notice($errs['top-accounts']) ?>
        <?php elseif (!$rows): ?><?= $none(t('مفيش بيانات في الفترة دي.')) ?>
        <?php else: ?>
          <div class="overflow-x-auto" tabindex="0" role="region" aria-labelledby="ia-acc">
            <table class="w-full text-sm">
              <thead><tr class="text-ink-500 text-xs border-b border-ink-200">
                <?php foreach ([t('الحساب'), t('رسائل وصلت'), t('رسائل اتبعتت'), t('محادثات'), t('اترد عليها'), t('الرد المعتاد')] as $i => $h): ?><th scope="col" class="text-start py-2 px-2 font-semibold whitespace-nowrap"><?= e($h) ?></th><?php endforeach; ?>
              </tr></thead>
              <tbody>
                <?php foreach ($rows as $a): $cv = (int)($a['conversations'] ?? 0); $rp = (int)($a['repliedCount'] ?? 0); ?>
                  <tr class="border-b border-ink-100">
                    <th scope="row" class="py-2 px-2 text-start font-normal"><p class="font-semibold text-ink-800" dir="auto"><?= e(stripos((string)($a['displayName'] ?? ''), 'sandbox') !== false ? t('رقم تجريبي') : (($a['displayName'] ?? '') ?: (($a['username'] ?? '') ?: t('حساب بلا اسم')))) ?></p><p class="text-[11px] text-ink-500"><?= e(platform_label($a['platform'] ?? '')) ?></p></th>
                    <td class="py-2 px-2 tabular-nums"><?= e(number_format((int)($a['received'] ?? 0))) ?></td>
                    <td class="py-2 px-2 tabular-nums"><?= e(number_format((int)($a['sent'] ?? 0))) ?></td>
                    <td class="py-2 px-2 tabular-nums"><?= e(number_format($cv)) ?></td>
                    <td class="py-2 px-2 tabular-nums whitespace-nowrap"><?= e(number_format($rp)) ?><?= $cv > 0 && $rp <= $cv ? ' <span class="text-xs text-ink-500">(' . round($rp / $cv * 100) . '%)</span>' : '' ?></td>
                    <td class="py-2 px-2 whitespace-nowrap"><?= $rp && isset($a['medianResponseSeconds']) ? e(an_duration((float)$a['medianResponseSeconds'])) : '-' ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php if ($allowed === null && count($rows) >= $TOP): ?><p class="text-xs text-ink-500 mt-2"><?= e(t('تظهر أعلى %s حسابات فقط.', $TOP)) ?></p><?php endif; ?>
        <?php endif; ?>
      </section>
      <?php endif; ?>

      <?php if (!$same && $allowed === null): ?>
      <!-- خريطة الأوقات -->
      <section class="card p-5" aria-labelledby="ia-heat">
        <h2 id="ia-heat" class="font-bold text-ink-900 mb-1"><?= e(t('أوقات وصول الرسائل')) ?></h2>
        <p class="text-xs text-ink-500 mb-3"><?= e(t('كل مربع يوم وساعة. كل ما اللون أغمق، كل ما الرسايل اللي بتوصل أكتر. بتوقيت الشركة (%s).', site_timezone())) ?></p>
        <?php if ($errs['heatmap']): ?><?= an_notice($errs['heatmap']) ?>
        <?php elseif ($hm === 0): ?><?= $none(t('مفيش رسائل وصلت في الفترة دي.'), '', 'clock') ?>
        <?php else: ?>
          <?= an_heatmap($grid, function ($d, $h, $v) use ($dn) { return $dn[$d] . ' ' . an_hour_label($h) . ' - ' . t('%s رسالة', (int)$v); }) ?>
          <p class="flex items-center gap-1.5 mt-3 text-[11px] text-ink-500"><span>0</span><?php foreach ([0, .25, .5, .75, 1] as $s): ?><span class="w-5 h-3 rounded" style="<?= e(an_heat_style($s)) ?>"></span><?php endforeach; ?><span><?= e(t('%s رسالة', $hm)) ?></span></p>
        <?php endif; ?>
      </section>
      <?php endif; ?>
      <?php if ($TM) ia2_section($TM, $none); ?>
    </div>
    <?php
};
// داخل صفحة التحليلات: المحتوى فقط بلا إطار الصفحة
if ($inline) { $__sec(); return; }
render(t('تحليلات الرسائل'), 'inbox_analytics', $__sec);
