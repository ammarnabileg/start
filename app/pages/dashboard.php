<?php
/**
 * الرئيسية: لوحة المتابعة اليومية للشركة.
 * كل جزء بيتحمّل لوحده وحسب صلاحية المستخدم، فلو جزء فشل الباقي بيشتغل.
 */
$err = null;
$z = zernio_or_null($err);
$pid = zernio_profile();
$tz = new DateTimeZone(site_timezone());

$try = function (callable $fn) {
    try {
        return [$fn(), null];
    } catch (Throwable $t) {
        error_log('dashboard: ' . $t->getMessage()); return [null, t('تعذّر تحميل هذا الجزء الآن. حدّث الصفحة بعد قليل.')]; // النص الأصلي للسجل فقط
    }
};

// تخصيص الرئيسية: محفوظ لكل مستخدم في كل شركة، فيظهر نفسه على كل أجهزته
$layK = 'dash_lay_' . (int)ws('id') . '_' . (int)(current_user()['id'] ?? 0);
$layIds = ['pulse', 'sales', 'tenders', 'last', 'todo', 'aiteam', 'journey', 'myday', 'brief', 'kpis', 'inbox', 'ads', 'upcoming', 'comments', 'accounts', 'activity'];
if (($_GET['ajax'] ?? '') === 'layout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf(); header('Content-Type: application/json; charset=utf-8');
    if (!empty($_POST['reset'])) { save_setting($layK, ''); echo '{"ok":true}'; exit; } // استعادة الترتيب الأصلي بإجراء صريح
    $in = is_string($_POST['lay'] ?? null) ? json_decode($_POST['lay'], true) : null; if (!is_array($in) || !is_array($in['order'] ?? null) && !is_array($in['hidden'] ?? null)) { http_response_code(422); echo '{"ok":false}'; exit; } // ما لا يُقرأ لا يمسح المحفوظ
    $cl = function ($v) use ($layIds) { return array_values(array_unique(array_intersect(array_filter((array)$v, 'is_string'), $layIds))); };
    save_setting($layK, json_encode(['order' => $cl($in['order'] ?? []), 'hidden' => $cl($in['hidden'] ?? [])]));
    echo '{"ok":true}'; exit;
}
$lay = json_decode((string)setting($layK, ''), true); $lay = is_array($lay) ? $lay : null;

// خطوات إعداد الشركة: إخفاؤها لهذا المستخدم في هذه الشركة، أو إعادتها
$suK = 'setup_skip_' . (int)ws('id') . '_' . (int)(current_user()['id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['setup'])) {
    save_setting($suK, $_POST['setup'] === 'skip' ? '1' : '');
    flash('info', $_POST['setup'] === 'skip' ? t('أُخفيت خطوات الإعداد. تجد زر إعادتها أسفل الصفحة الرئيسية.') : t('عادت خطوات الإعداد.')); redirect(url('dashboard'));
}

// «ما يحتاجك الآن»: تم، أو تأجيل إلى الغد، أو تراجع
if (($_GET['ajax'] ?? '') === 'todo' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf(); header('Content-Type: application/json; charset=utf-8');
    $tv = function (string $n): string { return is_string($_POST[$n] ?? null) ? $_POST[$n] : ''; };
    if (home_todo_set($tv('k'), $tv('act'), $tv('s'))) { echo '{"ok":true}'; exit; }
    http_response_code(422); echo json_encode(['ok' => false, 'error' => t('هذا البند لم يعد في القائمة. حدّث الصفحة ثم حاول.')], JSON_UNESCAPED_UNICODE); exit;
}

// كارت الإعلانات: بيتحمّل بعد الصفحة (طلب منفصل) عشان الرئيسية ما تستناش زيرنيو، ومتخزن 5 دقايق
if (($_GET['ajax'] ?? '') === 'ads') {
    header('Content-Type: text/html; charset=utf-8');
    if (!$z || !can('ads.view') || !module_enabled('ads')) exit;
    $ck = 'dash_ads_' . (int)ws('id') . '_' . lang(); // كان بيتحفظ HTML بلغة واحدة: الكارت كان بيظهر إنجليزي جوه الواجهة العربي
    if (!empty($_SESSION['dash_ads_force'])) { unset($_SESSION['dash_ads_force']); $z->freshen(); } // المحفوظ يُلغى، والطلبان يبقيان متوازيين
    if (isset($_SESSION[$ck]) && $_SESSION[$ck]['t'] > time() - 300) { echo $_SESSION[$ck]['h']; exit; }
    $today = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d');
    [$f7, $t7] = ads_date_range('7');
    try {
        $fxd = getenv('UI_FIXTURES');
        $fx = $fxd && is_file($fxd . '/ads.json') ? json_decode((string)file_get_contents($fxd . '/ads.json'), true) : null;
        $aq = function (string $f, string $t): array { return ['fromDate' => $f, 'toDate' => $t, 'limit' => 100]; };
        if (!$fx && method_exists($z, 'prefetch')) $z->prefetch([['/v1/ads/campaigns', $aq($f7, $t7) + ['profileId' => zernio_profile()]], ['/v1/ads/campaigns', $aq($today, $today) + ['profileId' => zernio_profile()]]]); // الأسبوع واليوم معًا
        $wk = $fx ?: ads_campaigns($z, ['fromDate' => $f7, 'toDate' => $t7, 'limit' => 100]);
        $td = $fx ? ['campaigns' => array_map(function ($c) { foreach ($c['metrics'] as $k => $v) $c['metrics'][$k] = is_numeric($v) && $k !== 'ctr' && $k !== 'cpc' ? $v / 7 : $v; return $c; }, $fx['campaigns'])] : ads_campaigns($z, ['fromDate' => $today, 'toDate' => $today, 'limit' => 100]);
    } catch (ZernioException $ex) {
        error_log('dashboard ads: ' . $ex->getMessage()); echo '<div class="px-5 pb-5 text-sm text-ink-500">' . e(t('تعذّر تحميل أرقام الإعلانات الآن.')) . ' <button type="button" class="link" data-ads-again>' . e(t('إعادة المحاولة')) . '</button></div>'; exit; // النص الأصلي بلغة واحدة ويذكر اسم الخدمة: للسجل فقط
    }
    $camps = $wk['campaigns'] ?? []; if (!$fx) ads_names_put($camps);
    $sum = function (array $list, string $k) { $o = []; foreach ($list as $c) { $cur = (string)($c['currency'] ?? ''); $o[$cur] = ($o[$cur] ?? 0) + (float)($c['metrics'][$k] ?? 0); } return array_filter($o); };
    $todaySpend = $sum($td['campaigns'] ?? [], 'spend'); $weekSpend = $sum($camps, 'spend');
    if (!$fx) home_spend_snap($weekSpend, (int)array_sum(array_map(function ($c) { return ads_results($c['metrics'] ?? []); }, $camps)));
    $active = count(array_filter($camps, function ($c) { return ($c['status'] ?? '') === 'active'; }));
    $res = 0; foreach ($camps as $c) $res += ads_results($c['metrics'] ?? []);
    // محتاجة انتباهك (نفس قواعد صفحة الحملات)
    $tI = 0; $tC = 0; foreach ($camps as $c) { $tI += (int)($c['metrics']['impressions'] ?? 0); $tC += (int)($c['metrics']['clicks'] ?? 0); } $avgCtr = $tI ? $tC / $tI * 100 : 0;
    $iss = []; $wst = adw_waste(array_map('ad_gallery_row', $camps)); // القواعد نفسها في صفحة الحملات: حملة الوعي أو التفاعل لا تُقاس بالتحويل
    foreach ($camps as $i => $c) {
        $m = $c['metrics'] ?? []; $st = (string)($c['status'] ?? ''); $n = (string)($c['campaignName'] ?? '');
        if ($st === 'rejected') $iss[] = [$c, 'red', t('مرفوضة من المنصة')];
        elseif (isset($wst[$i])) $iss[] = [$c, 'red', t('صرفت %s.', ads_money($m['spend'], $c['currency'] ?? null)) . ' ' . $wst[$i]];
        elseif ((int)($m['impressions'] ?? 0) >= 1000 && $avgCtr && ($ct = (float)($m['ctr'] ?? (int)($m['clicks'] ?? 0) / (int)$m['impressions'] * 100)) < $avgCtr * 0.6) $iss[] = [$c, 'amber', t('نسبة الضغط %s أقل من متوسط حساباتك %s', number_format($ct, 2) . '%', number_format($avgCtr, 2) . '%')];
        elseif ($st === 'pending_review') $iss[] = [$c, 'amber', t('لسه تحت المراجعة')];
    }
    $money = function (array $byCur) { return $byCur ? array_map(function ($v, $k) { return ads_money($v, $k ?: null); }, $byCur, array_keys($byCur)) : ['0']; };
    ob_start();
    if (!$camps): ?>
      <div class="px-5 pb-5 text-sm text-ink-500"><?= e(t('مفيش حملات شغالة آخر 7 أيام.')) ?>
        <?php if (can('ads.spend')): ?> <a href="<?= e(url('ad_builder')) ?>" class="link"><?= e(t('اعمل حملة')) ?></a><?php endif; ?></div>
    <?php else: ?>
      <div class="dash-am px-5">
        <?php foreach ([[t('صرف النهارده'), $money($todaySpend)], [t('صرف آخر 7 أيام'), $money($weekSpend)], [t('النتايج آخر 7 أيام'), [ads_num($res)]]] as [$l, $vs]): ?>
          <div class="rounded-xl bg-ink-50 p-3 min-w-0"><div class="text-[11px] text-ink-500"><?= e($l) ?></div>
            <?php foreach ($vs as $i => $v): ?><div class="tabular-nums <?= count($vs) > 1 ? 'text-xs font-medium text-ink-800' : 'font-semibold text-ink-900' ?> <?= $i ? '' : 'mt-1' ?>" dir="ltr" style="text-align:start"><?= e($v) ?></div><?php endforeach; ?></div>
        <?php endforeach; ?>
      </div>
      <div class="px-5 pt-3 text-xs text-ink-500"><?= e(t('%s حملة شغالة من %s', $active, count($camps))) ?></div>
      <div class="px-5 pt-3 pb-5 space-y-2">
        <?php if (!$iss && !$active): ?><p class="text-xs text-ink-500 flex flex-wrap items-center gap-2"><?= e(t('لا حملات نشطة الآن.')) ?><?php if (can('ads.spend')): ?><a class="link" href="<?= e(url('ad_builder')) ?>"><?= e(t('أنشئ حملة')) ?></a><?php endif; ?></p>
        <?php elseif (!$iss): ?><p class="text-xs text-lime-700 flex items-center gap-1.5"><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('كل الحملات تمام')) ?></p>
        <?php else: foreach (array_slice($iss, 0, 3) as [$c, $tone, $msg]): ?>
          <a href="<?= e(url('ad_campaign', ['id' => $c['platformCampaignId'], 'pf' => $c['platform']])) ?>" class="block rounded-xl border px-3 py-2 text-sm hover:shadow-sm transition <?= $tone === 'red' ? 'border-red-200 bg-red-50 text-red-800' : 'border-amber-200 bg-amber-50 text-amber-900' ?>">
            <b class="block truncate"><?= e($c['campaignName'] ?? '') ?></b><span class="text-xs"><?= e($msg) ?></span></a>
        <?php endforeach; if (count($iss) > 3): ?><a href="<?= e(url('ads')) ?>" class="link text-xs"><?= e(t('تنبيهات أخرى: %s', count($iss) - 3)) ?></a><?php endif; endif; ?>
      </div>
    <?php endif;
    $h = ob_get_clean();
    $_SESSION[$ck] = ['t' => time(), 'h' => $h];
    echo $h; exit;
}

// وكيل المحتوى: تشغيل/إيقاف وخطة فورية من كارت «فريقك النهارده»
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'agent_content' && function_exists('agent_cfg_save')) {
    check_csrf();
    if (can('posts.create') && can('ai.use') && module_enabled('studio')) {
        $awid = (int)ws('id');
        agent_cfg_save($awid, ['content_on' => !empty($_POST['content_on']), 'content_day' => max(0, min(6, (int)($_POST['content_day'] ?? 0))), 'content_count' => max(3, min(14, (int)($_POST['content_count'] ?? 5)))]);
        log_activity('content.agent_settings');
        if (!empty($_POST['run_now'])) {
            $made = 0; try { $made = (int)agent_content_tick($awid, true); } catch (Throwable $ex) { error_log('agent plan: ' . $ex->getMessage()); }
            $why = agent_log($awid)[0] ?? null; // السبب الحقيقي يسجّله الوكيل نفسه
            if ($made < 0) flash('info', t('كتابة الخطة جارية بالفعل. انتظر قليلًا ثم حدّث الصفحة.'));
            else flash($made ? 'success' : 'error', $made ? t('بدأت كتابة الخطة في الخلفية. تابعها في خطة المحتوى وراجعها قبل النشر.') : ($why && ($why['agent'] ?? '') === 'content' && (int)($why['t'] ?? 0) > time() - 3600 ? t((string)$why['text'], ...array_map('strval', (array)($why['args'] ?? []))) : t('تعذرت كتابة الخطة الآن. تأكد من ربط الذكاء الاصطناعي ومن اكتمال ملف الشركة.')));
        } else flash('success', t('حُفظت إعدادات وكيل المحتوى.'));
    } else flash('error', t('لا تملك صلاحية تعديل وكيل المحتوى.'));
    header('Location: ' . url('dashboard') . '#agent-today'); exit;
}

if (in_array($_GET['ajax'] ?? '', ['sales', 'sales_day'], true)) { session_write_close(); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); $hu = (int)(current_user()['id'] ?? 0); $hd = $_GET['ajax'] === 'sales' ? hs_data((int)ws('id'), $hu) : hs_day((int)ws('id'), $hu, $_GET['d'] ?? ''); if (!$hd['ok']) http_response_code(422); echo json_encode($hd, JSON_UNESCAPED_UNICODE); exit; }
if (($_GET['ajax'] ?? '') === 'desk') adk_ajax();
// فريق الوكلاء: حالة لحظية (أي وكيل شغّال دلوقتي) - طلب خفيف للـ polling
if (($_GET['ajax'] ?? '') === 'aiteam' && function_exists('ai_team_states')) {
    $out = (string)json_encode((array)json_decode(ai_team_states_shared((int)ws('id')), true) + ['live' => ail_state((int)ws('id'))], JSON_UNESCAPED_UNICODE); $tag = '"' . md5($out) . '"';
    header('Cache-Control: private, no-cache'); header('ETag: ' . $tag);
    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $tag) { http_response_code(304); exit; } // لم يتغيّر شيء
    header('Content-Type: application/json; charset=utf-8'); echo $out; exit;
}

// «تحديث»: مرة كل 30 ثانية على الأكثر، ثم نعود إلى الرابط النظيف حتى لا يعيد تحديث المتصفح جلب كل شيء
if (isset($_GET['refresh']) && !isset($_GET['ajax'])) {
    if ((int)($_SESSION['dash_rf'] ?? 0) > time() - 30) { flash('info', t('حُدّثت البيانات قبل لحظات. انتظر نصف دقيقة ثم حاول.')); header('Location: ' . url('dashboard')); exit; }
    $_SESSION['dash_rf'] = time(); foreach (array_keys($_SESSION) as $sk) if (strpos((string)$sk, 'dash_ads_' . (int)ws('id') . '_') === 0) unset($_SESSION[$sk]);
    $_SESSION['dash_ads_force'] = 1; if ($z) $z->freshen(); $dashRedirect = true; // الجلب نفسه بعد ظهور الصفحة
}
$d = ['accounts' => null, 'scheduled' => null, 'convs' => null, 'comments' => null, 'daily' => null];
$e = []; $dashHit = false;
$wantCm = can('comments.reply') && $lay && !in_array('comments', (array)$lay['hidden'], true); // التعليقات مخفية افتراضيًّا: لا نطلبها إلا لمن أظهرها
$locNow = new DateTime('now', $tz); $dFrom = (clone $locNow)->modify('-13 day')->format('Y-m-d'); $dTo = $locNow->format('Y-m-d'); // حدود الأيام بمنطقة الشركة
// كاش الرئيسية: كل فتحة للرئيسية كانت بتعمل 5 طلبات لـ Zernio (منها أرقام وتعليقات X وهي الأغلى).
// بنحفظ بيانات الرئيسية 5 دقايق لكل شركة وصلاحيات، والرسم البياني (14 يوم) 6 ساعات. «تحديث» بيجيبها من جديد.
$dashDir = UPLOADS_DIR . '/cache'; @mkdir($dashDir, 0750, true);
$dashPerm = implode(',', array_map(function ($k) { return can($k) ? 1 : 0; }, ['accounts.view', 'posts.create', 'posts.view', 'inbox.reply', 'comments.reply', 'analytics.view'])) . (module_enabled('analytics') ? 'a' : '') . ($wantCm ? 'c' : '');
$dashT = []; // وقت آخر جلب ناجح لكل قسم
$dashVer = $z && method_exists($z, 'postsVersion') ? (string)$z->postsVersion() : '';
$dashF = $dashDir . '/dash_' . (int)ws('id') . '_' . md5($dashPerm . '|' . $pid) . '.json';
$dailyF = $dashDir . '/dashd_' . (int)ws('id') . '_' . md5($pid . '|' . $dTo) . '.json';
if (!empty($dashRedirect)) { if (is_file($dailyF)) @touch($dailyF, 1); header('Location: ' . url('dashboard')); exit; } // نسخة الرسم تُعلَّم قديمة فتُجلب من جديد
$dashPut = function (string $f, $data) { $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp'; if (@file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE)) !== false) @rename($tmp, $f); }; // كتابة ذرّية
if (mt_rand(1, 50) === 1) foreach ((array)glob($dashDir . '/dash*') as $of) if (@filemtime($of) < time() - 86400) @unlink($of); // تنظيف الملفات القديمة
$dashFresh = is_file($dashF) && filemtime($dashF) > time() - 300;
$dailyFresh = is_file($dailyF) && filemtime($dailyF) > time() - 6 * 3600;
if ($z && $dashFresh) { $cd = json_decode((string)@file_get_contents($dashF), true); if (is_array($cd) && (string)($cd['__v'] ?? '') === $dashVer && (empty($cd['__e']) || filemtime($dashF) > time() - 60)) { $e = (array)($cd['__e'] ?? []); $dashT = (array)($cd['__t'] ?? []); unset($cd['__v'], $cd['__e'], $cd['__t']); $d = array_merge($d, $cd); $dashHit = true; } }
// لا ننتظر المنصة قبل إظهار الصفحة: تظهر بآخر نسخة محفوظة (أو بأماكن فارغة)، ثم يطلب المتصفح ajax=fill ويبدّل البطاقات وحدها
$dashFill = ($_GET['ajax'] ?? '') === 'fill'; $dashWait = $z && !$dashHit && !$dashFill;
if ($dashWait && is_file($dashF) && filemtime($dashF) > time() - 86400) { $cd = json_decode((string)@file_get_contents($dashF), true); if (is_array($cd)) { $dashT = (array)($cd['__t'] ?? []); unset($cd['__v'], $cd['__e'], $cd['__t']); $d = array_merge($d, $cd); } }
if ($dashFill) session_write_close(); // الجلب قد يطول، فلا يحجز بقية الصفحات
if ($z && !$dashHit && $dashFill) {
    // الطلبات كلها في نفس الوقت بدل واحد ورا التاني (ده كان سبب بطء الرئيسية)
    if (method_exists($z, 'prefetch')) { try { $z->prefetch(array_values(array_filter([
        (can('accounts.view') || can('posts.create')) ? ['/v1/accounts', ['profileId' => $pid]] : null,
        can('posts.view') ? ['/v1/posts', ['status' => 'scheduled', 'limit' => 50, 'sortBy' => 'scheduled-asc', 'profileId' => $pid]] : null,
        can('inbox.reply') ? ['/v1/inbox/conversations', ['limit' => 30, 'profileId' => $pid]] : null,
        $wantCm ? ['/v1/inbox/comments', ['limit' => 5, 'minComments' => 1, 'profileId' => $pid]] : null,
        (can('analytics.view') && module_enabled('analytics') && !$dailyFresh) ? ['/v1/analytics/daily-metrics', ['profileId' => $pid, 'fromDate' => $dFrom, 'toDate' => $dTo]] : null,
    ]))); } catch (Throwable $t) {} }
    if (can('accounts.view') || can('posts.create')) [$d['accounts'], $e['accounts']] = $try(function () use ($z, $pid) { return $z->allAccounts($pid); });
    if (can('posts.view')) [$d['scheduled'], $e['scheduled']] = $try(function () use ($z, $pid) {
        return $z->posts(['status' => 'scheduled', 'limit' => 50, 'sortBy' => 'scheduled-asc', 'profileId' => $pid]);
    });
    if (can('inbox.reply')) [$d['convs'], $e['convs']] = $try(function () use ($z, $pid) { return $z->conversations(['limit' => 30, 'profileId' => $pid])['data'] ?? []; });
    if ($wantCm) [$d['comments'], $e['comments']] = $try(function () use ($z, $pid) { return $z->commentedPosts(['limit' => 5, 'minComments' => 1, 'profileId' => $pid])['data'] ?? []; });
    if (can('analytics.view') && module_enabled('analytics') && function_exists('an_daily_metrics')) {
        $cdd = $dailyFresh ? json_decode((string)@file_get_contents($dailyF), true) : null;
        if (is_array($cdd)) $d['daily'] = $cdd;
        else {
            [$d['daily'], $e['daily']] = $try(function () use ($z, $pid, $dFrom, $dTo) {
                return an_daily_metrics($z, ['profileId' => $pid, 'fromDate' => $dFrom, 'toDate' => $dTo]);
            });
            if (empty($e['daily']) && is_array($d['daily'])) $dashPut($dailyF, $d['daily']);
        }
    }
    // نحفظ بس لو كل الطلبات نجحت (مانحفظش خطأ مؤقت 5 دقايق)
    // عند فشل بعض الطلبات نحفظ الناجح دقيقة واحدة فقط، حتى لا تتكرر الطلبات الخمسة مع كل فتح والعطل قائم
    foreach ($d as $k => $v) if ($v !== null && empty($e[$k])) $dashT[$k] = time();
    if (isset($dashT['daily']) && $dailyFresh) $dashT['daily'] = (int)@filemtime($dailyF);
    if (array_filter($e) && is_file($dashF)) { $old = json_decode((string)@file_get_contents($dashF), true); if (is_array($old)) foreach (array_keys(array_filter($e)) as $ek) if (($d[$ek] ?? null) === null && isset($old[$ek])) { $d[$ek] = $old[$ek]; $dashT[$ek] = (int)($old['__t'][$ek] ?? filemtime($dashF)); } } // القسم الذي تعذر جلبه يبقى بآخر نسخة سليمة
    $dashPut($dashF, $d + ['__v' => $dashVer, '__t' => $dashT] + (array_filter($e) ? ['__e' => array_filter($e)] : []));
}
if ($dashFill) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => (bool)$z]); exit; }
// حسابات العضو المسموحة فقط: التصفية بعد القراءة لأن الملف المحفوظ مشترك بين الأعضاء
$convFull = is_array($d['convs']) && count($d['convs']) >= 30; $schMore = (int)($d['scheduled']['pagination']['total'] ?? 0) > count((array)($d['scheduled']['posts'] ?? [])); // هل القائمة جزء من كل؟ يُحسب قبل التصفية
$al = function_exists('acc_allowed') ? acc_allowed() : null;
if ($al !== null) {
    if (is_array($d['accounts'])) $d['accounts'] = array_values(acc_filter($d['accounts']));
    foreach (['convs', 'comments'] as $k) if (is_array($d[$k])) $d[$k] = array_values(array_filter($d[$k], function ($x) use ($al) { return in_array((string)($x['accountId'] ?? ''), $al, true); }));
    if (isset($d['scheduled']['posts'])) { $d['scheduled']['posts'] = array_values(array_filter($d['scheduled']['posts'], function ($x) use ($al) { foreach ((array)($x['platforms'] ?? []) as $pl) { $ai = $pl['accountId'] ?? ''; if (in_array((string)(is_array($ai) ? ($ai['_id'] ?? '') : $ai), $al, true)) return true; } return false; })); $d['scheduled']['pagination']['total'] = count($d['scheduled']['posts']); }
    $d['daily'] = null; unset($e['daily']); // أرقام الظهور للشركة كلها، فلا تظهر لعضو مقيّد بحسابات
}
if (is_array($d['comments'])) $d['comments'] = array_slice(array_values(array_filter($d['comments'], function ($x) { return (int)($x['commentCount'] ?? 0) > 0; })), 0, 5); // المنصة قد تعيد منشورات بلا تعليقات وأكثر من المطلوب

// نشاط الفريق من سجل البرنامج (من غير طلبات خارجية)
$activity = [];
$actShow = ['post.create', 'post.delete', 'inbox.reply', 'comment.reply', 'comment.delete', 'account.connect', 'account.disconnect', 'team.invite', 'team.remove', 'invite.accept', 'post.update', 'broadcast.send', 'comment.reply_bulk', 'comment.hide_bulk', 'inbox.assign', 'post.duplicate', 'post.retry', 'post.create_pro', 'review.reply', 'campaign.create', 'automation.create', 'ai.image'];
try {
    $st = db()->prepare("SELECT a.action, a.details, a.created_at, TIMESTAMPDIFF(SECOND, a.created_at, NOW()) AS ago, a.user_id, u.name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id
        WHERE a.workspace_id = ? AND a.action IN ('" . implode("','", $actShow) . "') ORDER BY a.id DESC LIMIT 60"); // نشاط له معنى بس (منشورات، ردود، عملاء، حملات) - مش حفظ إعدادات
    $st->execute([(int)ws('id')]);
    foreach ($st->fetchAll() as $r) {
        $last = count($activity) - 1;
        if ($last >= 0 && $activity[$last]['action'] === $r['action'] && $activity[$last]['name'] === $r['name']) { $activity[$last]['n']++; $activity[$last]['first'] = $r['created_at']; continue; }
        if (count($activity) >= 5) break;
        $r['n'] = 1; $r['first'] = $r['created_at']; $activity[] = $r;
    }
} catch (Throwable $t) {
}
$postedBefore = false;
try {
    $st = db()->prepare("SELECT SUM(action <> 'post.delete') > SUM(action = 'post.delete') FROM activity_log WHERE workspace_id = ? AND action IN ('post.create', 'post.create_pro', 'post.delete')");
    $st->execute([(int)ws('id')]);
    $postedBefore = (bool)$st->fetchColumn();
} catch (Throwable $t) {
}
$teamCount = 0;
try {
    $st = db()->prepare("SELECT COUNT(*) FROM workspace_users WHERE workspace_id = ? AND status = 'active'");
    $st->execute([(int)ws('id')]);
    $teamCount = (int)$st->fetchColumn();
} catch (Throwable $t) {
}

/** تاريخ باسم اليوم بلغة المستخدم */
function dash_day(?string $iso, bool $time = false): string
{
    if (!$iso) return '';
    $names = [t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')];
    $w = (int)fmt_date($iso, 'w');
    return $names[$w] . ' ' . fmt_date($iso, 'd/m') . ($time ? ' · ' . fmt_date($iso, 'h:i A') : '');
}

/** وصف مفهوم لأشهر العمليات في السجل */
function dash_action(string $a): string
{
    $map = [
        'post.create' => t('عمل منشور'), 'post.delete' => t('حذف منشور'), 'inbox.reply' => t('رد على رسالة'), 'comment.reply' => t('رد على تعليق'),
        'comment.delete' => t('حذف تعليق'), 'account.connect' => t('بدأ ربط حساب'), 'account.disconnect' => t('فصل حساب'),
        'team.invite' => t('دعا عضو جديد'), 'team.role' => t('غيّر دور عضو'), 'connector.save' => t('حدّث التكاملات'), 'settings.update' => t('عدّل الإعدادات'),
        'team.role_create' => t('عمل دور جديد'), 'team.role_update' => t('عدّل دور'), 'team.role_delete' => t('حذف دور'), 'team.remove' => t('شال عضو من الفريق'),
        'team.transfer_ownership' => t('نقل ملكية الشركة'), 'team.invite_link' => t('عمل لينك دعوة'), 'connector.delete' => t('فصل اتصال'),
        'inbox.private_reply' => t('بعت رد خاص على تعليق'), 'inbox.archive' => t('أرشف محادثة'), 'post.update' => t('عدّل منشور'),
        'broadcast.create' => t('جهّز رسالة جماعية'), 'broadcast.send' => t('بعت رسالة جماعية'), 'invite.accept' => t('انضم للشركة'), 'workspace.add' => t('عمل الشركة'),
        'kb.save' => t('حدّث قاعدة المعرفة'), 'kb.file' => t('رفع ملف لقاعدة المعرفة'), 'automation.create' => t('عمل رد تلقائي'), 'automation.update' => t('عدّل رد تلقائي'), 'automation.delete' => t('حذف رد تلقائي'),
        'workflow.create' => t('عمل Workflow'), 'workflow.delete' => t('حذف Workflow'), 'campaign.create' => t('بدأ حملة رسائل'), 'comment.reply_bulk' => t('رد على كذا تعليق'), 'comment.hide_bulk' => t('أخفى كذا تعليق'),
        'inbox.assign' => t('أسند محادثة'), 'inbox.bulk' => t('عمل إجراء على كذا محادثة'), 'post.duplicate' => t('كرر منشور'), 'post.retry' => t('أعاد محاولة نشر منشور'), 'post.create_pro' => t('عمل منشور'),
        'ai.auto_reply' => t('جهّز رد تلقائي بالذكاء الاصطناعي'), 'ai.image' => t('ولّد صورة بالذكاء الاصطناعي'), 'review.reply' => t('رد على تقييم'), 'contact.import' => t('استورد جهات اتصال'),
    ];
    if (isset($map[$a])) return $map[$a];
    // أي عملية تانية: نعرض قسمها بشكل مفهوم بدل الاسم التقني
    $areas = ['post' => t('المنشورات'), 'inbox' => t('الرسائل'), 'comment' => t('التعليقات'), 'team' => t('الفريق'), 'account' => t('الحسابات'),
        'broadcast' => t('واتساب'), 'sequence' => t('واتساب'), 'template' => t('واتساب'), 'wa_template' => t('واتساب'), 'wa_profile' => t('واتساب'), 'ads' => t('الإعلانات'), 'gmb' => 'Google Business', 'phone' => t('الهاتف'),
        'kb' => t('قاعدة المعرفة'), 'automation' => t('الردود التلقائية'), 'workflow' => t('الـ Workflows'), 'ai' => t('الذكاء الاصطناعي'), 'connector' => t('التكاملات'), 'contact' => t('جهات الاتصال'), 'queue' => t('مواعيد الطابور'), 'reports' => t('التقارير'), 'alerts' => t('التنبيهات'), 'call' => t('الهاتف'), 'sms' => t('الهاتف'), 'review' => 'Google Business', 'goals' => t('الأهداف'), 'analytics' => t('التحليلات'), 'campaign' => t('الرسائل')];
    $area = explode('.', $a)[0];
    return t('عمل تغيير في %s', $areas[$area] ?? $area);
}

render(t('الرئيسية'), 'dashboard', function () use ($z, $d, $e, $activity, $teamCount, $tz, $postedBefore, $dashT, $wantCm, $lay, $convFull, $schMore, $al, $dashWait) {
    $sk = fn(string $w, string $cls = 'card p-5') => '<div class="' . $cls . ' animate-pulse" data-w="' . $w . '" data-wait aria-busy="true"><div class="h-5 w-32 rounded bg-ink-100"></div><div class="h-12 rounded-xl bg-ink-100 mt-4"></div><div class="h-12 rounded-xl bg-ink-100 mt-2"></div></div>';
    $go = function (string $p, array $a = []) { $m = page_module($p); $r = page_permission($p); return (!$m || module_enabled($m)) && (!$r || can($r)) ? url($p, $a) : ''; }; // رابط يظهر لمن يستطيع فتحه فقط
    $dt = array_diff_key($dashT, ['daily' => 1]); $ageM = $dt ? max(1, (int)round((time() - min($dt)) / 60)) : 0; // عمر أقدم قسم ظاهر
    $now = new DateTime('now', $tz);
    $h = (int)$now->format('G');
    $greet = ($h >= 4 && $h < 12) ? t('صباح الخير') : t('مساء الخير');
    $fnp = preg_split('/\s+/u', trim((string)(current_user()['name'] ?? ''))); $firstName = (string)($fnp[0] ?? '');
    if (isset($fnp[1]) && in_array(mb_strtolower($firstName), ['عبد', 'أبو', 'ابو', 'أم', 'ام', 'بن', 'abd', 'abdul', 'abdel', 'abu', 'umm'], true)) $firstName .= ' ' . $fnp[1];
    $u = current_user();
    $accounts = $d['accounts'] ?? [];
    $bad = array_values(array_filter($accounts, function ($a) { return !empty($a['needsReconnection']) || (isset($a['isActive']) && !$a['isActive']); }));
    $convs = $d['convs'] ?? [];
    $unread = array_values(array_filter($convs, function ($c) { return !empty($c['unreadCount']); }));
    $unreadTotal = array_sum(array_map(function ($c) { return (int)$c['unreadCount']; }, $unread));
    $allScheduled = $d['scheduled']['posts'] ?? [];
    $late = count($allScheduled); $allScheduled = array_values(array_filter($allScheduled, function ($p) { return strtotime((string)($p['scheduledFor'] ?? '')) > time(); })); $late -= count($allScheduled); // ما فات موعده ليس قادمًا
    $scheduled = array_slice($allScheduled, 0, 6);
    $scheduledTotal = max(count($allScheduled), (int)($d['scheduled']['pagination']['total'] ?? 0) - $late);
    $lastP = $allScheduled ? strtotime((string)$allScheduled[count($allScheduled) - 1]['scheduledFor']) : 0; $cut = $schMore && $lastP ? fmt_date(gmdate('c', $lastP), 'Y-m-d') : ''; // بعد هذا اليوم لا نعرف العدد
    // الأسبوع الجاي: عدد المنشورات في كل يوم
    $week = [];
    for ($i = 0; $i < 7; $i++) { $dt = (clone $now)->setTime(0, 0)->modify('+' . $i . ' day'); $week[$dt->format('Y-m-d')] = ['dt' => $dt, 'n' => 0, 'pf' => []]; }
    foreach ($allScheduled as $sp) { $k = fmt_date($sp['scheduledFor'] ?? null, 'Y-m-d'); if (isset($week[$k])) { $week[$k]['n']++; foreach ($sp['platforms'] ?? [] as $pl) $week[$k]['pf'][(string)($pl['platform'] ?? '')] = 1; } }
    $todayN = reset($week)['n'];
    $emptyDays = 0; $tdy = $now->format('Y-m-d'); foreach ($week as $k => $w) if ($k !== $tdy && !$w['n'] && ($cut === '' || $k <= $cut)) $emptyDays++;

    // الوصول: آخر 7 أيام مقابل الـ 7 اللي قبلهم
    $series = [];
    for ($i = 13; $i >= 0; $i--) $series[(clone $now)->modify('-' . $i . ' day')->format('Y-m-d')] = 0; // بمنطقة الشركة الزمنية كصفحة التحليلات
    foreach ((array)$d['daily'] as $row) {
        if (isset($series[$row['date'] ?? ''])) $series[$row['date']] = (float)($row['metrics']['impressions'] ?? 0);
    }
    $vals = array_values($series);
    $last7 = array_sum(array_slice($vals, 7));
    $prev7 = array_sum(array_slice($vals, 0, 7));
    $change = $prev7 > 0 ? round(($last7 - $prev7) / $prev7 * 100) : null;
    $spark = function (array $v) {
        $v = array_slice($v, -7);
        $mx = max($v) ?: 1;
        $pts = [];
        foreach ($v as $i => $x) $pts[] = round($i / 6 * 100, 1) . ',' . round(30 - $x / $mx * 26, 1);
        return '<svg viewBox="0 0 100 32" preserveAspectRatio="none" class="w-24 h-8" dir="ltr" role="img" aria-label="' . e(t('منحنى الظهور في آخر 7 أيام')) . '"><polyline fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" points="' . implode(' ', $pts) . '"/></svg>';
    };

    // قائمة البداية للشركة الجديدة
    $steps = [];
    $suSkip = setting('setup_skip_' . (int)ws('id') . '_' . (int)(current_user()['id'] ?? 0), '') === '1';
    if (is_ws_owner()) {
        $kbS0 = kb_schema(); $kbD0 = kb_get((int)ws('id')); $kb0 = 0; foreach ($kbS0 as $k => $sd) if (!empty($kbD0[$k]) && kb_filled((array)$kbD0[$k], (string)($sd['type'] ?? 'fields'))) $kb0++;
        $steps = [
            [t('عرّفنا بشركتك وخدماتها'), $kb0 * 100 >= 60 * count($kbS0), url('knowledge')],
            [t('اربط خدمة النشر'), Zernio::configured(), url('connectors')],
            [t('اربط أول حساب سوشيال ميديا'), count($accounts) > 0, url('accounts')],
            [t('اعمل أول منشور'), !empty($scheduled) || $postedBefore, url('compose')],
            [t('ضيف حد من فريقك'), $teamCount > 1, url('team')],
        ];
    }
    $stepsDone = count(array_filter($steps, function ($s) { return $s[1]; }));
    ?>

    <!-- الترحيب -->
    <div class="flex flex-wrap items-end justify-between gap-4 mb-6">
      <div>
        <p class="text-sm text-ink-500"><?= e(dash_day($now->format('c'))) ?> · <?= e(ws('name')) ?></p>
        <h1 class="text-2xl sm:text-3xl font-semibold text-ink-900 mt-1"><?= e(t('%s، %s', $greet, $firstName)) ?></h1>
      </div>
      <div class="flex flex-wrap gap-2">
        <?php $qa = array_filter([[t('منشور'), 'pencil', $go('compose')], [t('عميل'), 'user', ($u0 = $go('prospects')) !== '' ? $u0 . '#add' : ''], [t('حملة إعلانية'), 'target', can('ads.spend') ? $go('ad_builder', ['new' => 1]) : ''], [t('نموذج'), 'file', $go('forms')]], function ($x) { return $x[2] !== ''; });
        if (count($qa) === 1): $q1 = reset($qa); ?><a href="<?= e($q1[2]) ?>" class="btn-primary">+ <?= e($q1[0]) ?></a>
        <?php elseif ($qa): ?><details class="dqa"><summary class="btn-primary"><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('إضافة')) ?></summary><div><?php foreach ($qa as [$ql, $qi, $qu]): ?><a href="<?= e($qu) ?>"><?= ui_icon($qi, 'w-4 h-4') ?><?= e($ql) ?></a><?php endforeach; ?></div></details><?php endif; ?>
        <?php if ($z): ?><a href="<?= e(url('dashboard', ['refresh' => 1])) ?>" id="dash-refresh" class="tb px-3 gap-1.5 text-sm" title="<?= e($ageM ? t('البيانات محفوظة منذ %s دقيقة. اضغط لجلبها من جديد.', $ageM) : t('جلب البيانات من جديد')) ?>"><?= ui_icon('refresh', 'w-4 h-4') ?><span class="hidden sm:inline"><?= e(t('تحديث')) ?></span></a><?php endif; ?>
        <?php if ($z): ?><span id="dash-age" class="self-center text-[11px] text-ink-500" role="status"><?= e($dashWait ? t('جارٍ تحديث البيانات…') : ($ageM ? t('محدّثة منذ %s د', $ageM) : '')) ?></span><?php endif; ?>
        <button type="button" id="dash-edit" aria-pressed="false" class="tb px-3 gap-1.5 text-sm" title="<?= e(t('تخصيص الرئيسية')) ?>"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24"><path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/></svg><span class="hidden sm:inline"><?= e(t('تخصيص')) ?></span></button>
      </div>
    </div>

    <?php if (function_exists('ai_team_svg')): /* فريق الوكلاء: 8 وكلاء بيشتغلوا لحظيًا مع نشاط كل فانكشن */ ?>
      <details class="mb-6 dh-team" data-w="aiteam" open><summary><?= ui_icon('users', 'w-4 h-4') ?><b><?= e(t('فريق الوكلاء')) ?></b><?= ui_icon('chevron', 'w-4 h-4 dh-ch') ?></summary>
        <script>try { if (innerWidth < 768 && localStorage.getItem('dash_team_open') !== '1') document.currentScript.parentNode.open = false; } catch (e) {}</script>
        <?= ai_team_svg((string)ws('name'), ai_team_states((int)ws('id'))) ?>
        <?= ail_panel((int)ws('id')) ?>
        <?= function_exists('agent_today_card') ? agent_today_card((int)ws('id')) : '' ?>
      </details>
      <script>
      (function () {
        var box = document.getElementById('ai-workforce'); if (!box) return;
        function apply(s) { if (window.AIWorkforceSignals && s) window.AIWorkforceSignals.setStates(s); }
        var busy = 0; function poll() {
          if (busy || document.hidden || !box.isConnected || !box.closest('details').open) return; // مطوي أو مخفي: لا يراه أحد
          busy = 1; setTimeout(function () { busy = 0; }, 12000);
          fetch(<?= json_encode(url('dashboard', ['ajax' => 'aiteam', 'w' => (int)ws('id')]), JSON_HEX_TAG) ?>, { headers: { 'X-Requested-With': 'fetch' }, cache: 'no-cache' })
            .then(function (r) { if (r.status === 401 || r.status === 403 || r.status === 409 || r.redirected) { slow = 10; return null; } slow = 1; var at = Date.parse(r.headers.get('Date') || '') / 1000; return r.ok ? r.json().then(function (s) { if (s.live && window.AILive) window.AILive.set(s.live, at); return s; }) : null; }).then(function (s) { if (s) apply(s); }).catch(function () {}).then(function () { busy = 0; });
        }
        // نزامن فورًا مع نشاط الشركة الحالية (مش بننتظر 9 ثواني) عشان ما تظهرش حالة شركة سابقة بعد التبديل
        var slow = 1, tick = 0; setInterval(function () { if (++tick % slow === 0) poll(); }, 3000); poll();
        document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); }); box.closest('details').addEventListener('toggle', poll);
        window.addEventListener('pageshow', function (e) { if (e.persisted) poll(); }); window.addEventListener('focus', poll); window.addEventListener('online', poll);
      })();
      </script>
    <?php endif; ?>

    <?= function_exists('dash_v2_style') ? dash_v2_style() : '' ?>

    <?php if (!$z && !($steps && $stepsDone < count($steps) && !$suSkip)): echo '<div class="mb-6 no-api-wrap">'; no_api_box(); echo '</div>'; endif; /* الباقي (المتابعات والمهام) يفضل ظاهر */ ?>

    <?php if ($steps && $stepsDone < count($steps) && !$suSkip && (!$dashWait || $d['accounts'] !== null)): ?>
      <!-- قائمة البداية -->
      <div class="card p-5 mb-6" data-dv="setup">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
          <div class="flex-1"><b class="text-ink-900"><?= e(t('خطوات إعداد شركتك')) ?></b>
            <p class="text-xs text-ink-500"><?= e(t('أُنجز %s من %s', $stepsDone, count($steps))) ?></p></div>
          <div class="w-40 h-2 rounded-full bg-ink-100"><div class="h-2 rounded-full bg-gradient-to-l from-brand-600 to-lime-500" style="width:<?= (int)round($stepsDone / count($steps) * 100) ?>%"></div></div>
          <form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="setup" value="skip"><button class="link text-sm"><?= e(t('تخطي الإعداد')) ?></button></form>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
          <?php foreach ($steps as $i => [$l, $done, $href]): ?>
            <a href="<?= e($href) ?>" class="flex items-center gap-3 rounded-xl border px-4 py-3 text-sm transition <?= $done ? 'border-lime-200 bg-lime-50 text-lime-700' : 'border-ink-200 hover:border-brand-300 hover:bg-brand-50' ?>">
              <span class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-semibold <?= $done ? 'bg-lime-500 text-white' : 'bg-ink-100 text-ink-600' ?>"><?= $done ? '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg>' : $i + 1 ?></span>
              <span class="<?= $done ? 'line-through opacity-70' : 'text-ink-800' ?>"><?= e($l) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>


    <?= home_todo_html(home_todo($d, $bad, $unread, $go)) ?>

    <?php $secN = ['accounts' => t('الحسابات'), 'scheduled' => t('المنشورات'), 'convs' => t('الرسائل'), 'comments' => t('التعليقات'), 'daily' => t('التحليلات')]; $bads = array_intersect_key($secN, array_filter($e)); if ($z && $bads): ?>
      <div id="dash-bad" class="flex flex-wrap items-center gap-2 mb-6 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 px-4 py-3 text-sm" role="status"><?= ui_icon('alert', 'w-4 h-4') ?><span class="flex-1"><?= e(t('تعذر تحديث هذه الأقسام الآن: %s. قد تظهر بآخر بيانات محفوظة أو تختفي مؤقتًا.', implode(lang() === 'ar' ? '، ' : ', ', $bads))) ?></span><a class="font-medium" href="<?= e(url('dashboard', ['refresh' => 1])) ?>"><?= e(t('إعادة المحاولة')) ?></a></div>
    <?php endif; ?>

    <?php if ($dashWait && $d['scheduled'] === null && can('posts.view')) echo $sk('brief', 'card p-5 mb-6'); ?>
    <?php if ($z && $d['scheduled'] !== null): /* بلا جدول ولا شارات: البطاقة فارغة */ ?>
    <!-- ملخص اليوم + منشور سريع -->
    <div class="mb-6" data-w="brief">
      <div class="card p-5 relative overflow-hidden">
        <div class="absolute -top-16 -end-16 w-56 h-56 rounded-full bg-gradient-to-br from-brand-500/10 to-cyan-400/10 blur-2xl pointer-events-none"></div>
        <b class="text-sm text-ink-900"><?= e(t('النهارده')) ?></b>
        <div class="flex flex-wrap gap-2 mt-3">
          <?php
          $chips = [];
          if ($d['scheduled'] !== null && $emptyDays) $chips[] = [t('أيام بلا منشورات من الغد: %s', $emptyDays), $go('posts', ['view' => 'cal']), 'border-ink-200 bg-white text-ink-700', 'clock'];
          foreach ($chips as [$cl, $ch, $cc, $ci]): ?>
            <a href="<?= e($ch) ?>" class="inline-flex items-center gap-2 rounded-xl border px-3 py-2 text-sm font-medium transition hover:-translate-y-0.5 hover:shadow-sm <?= $cc ?>"><?= ui_icon($ci, 'w-4 h-4') ?><?= e($cl) ?></a>
          <?php endforeach; ?>
        </div>
        <?php if ($d['scheduled'] !== null): ?>
        <div id="dash-week" class="grid grid-cols-7 gap-1.5 mt-5">
          <?php foreach ($week as $wk => $w): $isT = $wk === $now->format('Y-m-d'); $past = $isT && (int)$now->format('G') >= 22; ?>
            <div class="group relative rounded-xl border <?= $isT ? 'border-brand-300 bg-brand-50/60' : 'border-ink-200 bg-white' ?> p-2 text-center transition hover:border-brand-300">
              <?php $wi = (int)$w['dt']->format('w'); ?><div class="text-[11px] text-ink-500"><?php if ($isT): ?><?= e(t('النهارده')) ?><?php else: ?><span class="wk-l"><?= e([t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')][$wi]) ?></span><span class="wk-s"><?= e(lang() === 'ar' ? ['أحد', 'اثنين', 'ثلاثاء', 'أربعاء', 'خميس', 'جمعة', 'سبت'][$wi] : $w['dt']->format('D')) ?></span><?php endif; ?></div>
              <div class="text-sm font-semibold text-ink-900 tabular-nums"><?= $w['dt']->format('j') ?></div>
              <?php if ($w['n']): ?>
                <a href="<?= e(url('posts', ['view' => 'cal', 'd' => $wk])) ?>" class="dash-dn mt-1 flex items-center justify-center gap-0.5" aria-label="<?= e(t('منشورات %s: %s', dash_day($w['dt']->format('c')), $w['n'])) ?>"><span class="rounded-full bg-brand-600 text-[#fff] text-[10px] px-1.5 tabular-nums"><?= $w['n'] ?></span></a>
                <div class="flex justify-center gap-0.5 mt-1"><?php foreach (array_slice(array_keys($w['pf']), 0, 3) as $pp) echo platform_icon($pp, 'w-3 h-3'); ?></div>
              <?php elseif ($cut !== '' && $wk > $cut): ?><div class="mt-1 h-6 text-ink-400" title="<?= e(t('لم يُحمّل عدد هذا اليوم. افتح التقويم.')) ?>">-</div>
              <?php elseif (can('posts.create') && !$past): ?>
                <a href="<?= e(url('compose', ['when' => $w['dt']->format('Y-m-d') . 'T' . ($isT ? (new DateTime('+1 hour', $tz))->format('H') . ':00' : '10:00')])) ?>" class="dash-add mt-1 mx-auto w-6 h-6 rounded-lg border border-dashed border-ink-300 text-ink-400 flex items-center justify-center text-sm transition group-hover:border-brand-400 group-hover:text-brand-600 group-hover:bg-brand-50" title="<?= e(t('منشور جديد في اليوم ده')) ?>">+</a>
              <?php else: ?><div class="mt-1 h-6"></div><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- الأرقام -->
    <?php ob_start();
      $kpis = [];
      if ($d['accounts'] !== null) {
          $plats = array_unique(array_column($accounts, 'platform'));
          $kpis[] = [t('الحسابات المربوطة'), count($accounts), '<span class="flex -space-x-1.5 rtl:space-x-reverse">' . implode('', array_map(function ($p) { return platform_icon((string)$p, 'w-5 h-5', 'badge'); }, array_slice($plats, 0, 6))) . '</span>', url('accounts')];
      }
      if ($d['scheduled'] !== null) {
          $next = $scheduled[0]['scheduledFor'] ?? null;
          $kpis[] = [t('منشورات مجدولة'), $scheduledTotal, '<span class="text-xs text-ink-500">' . e($al !== null && $schMore ? t('ضمن أقرب 50 منشورًا للشركة') : '') . ($al !== null && $schMore ? '<br>' : '') . e($next ? t('الجاي: %s', fmt_date($next, 'd/m h:i A')) : t('مفيش حاجة مجدولة')) . '</span>', url('posts', ['status' => 'scheduled', 'view' => 'list'])];
      }
      if ($d['convs'] !== null) {
          $kpis[] = [t('رسائل غير مقروءة'), $unreadTotal, '<span class="text-xs text-ink-500">' . e($convFull ? t('من أحدث 30 محادثة فقط') : ($unread ? t('في %s محادثة', count($unread)) : '')) . '</span>', url('inbox')];
      }
      if ($d['daily'] !== null) {
          $chg = $change === null ? ($last7 > 0 ? '<span class="text-xs font-medium text-lime-700">' . e(t('جديد')) . '</span>' : '') : '<span class="text-xs font-medium ' . ($change >= 0 ? 'text-lime-700' : 'text-red-600') . '">' . ($change >= 0 ? '▲ ' : '▼ ') . abs($change) . '%</span>';
          $kpis[] = [t('الظهور آخر 7 أيام'), (int)$last7, '<span class="flex items-center gap-2 text-brand-600">' . $spark($vals) . $chg . '</span>' . (!empty($e['daily']) && !empty($dashT['daily']) ? '<span class="block w-full text-[11px] text-amber-700">' . e(t('آخر تحديث ناجح: %s', fmt_date(gmdate('c', (int)$dashT['daily']), 'd/m h:i A'))) . '</span>' : ''), url('analytics')];
      }
      ob_end_clean(); $kn = count($kpis); if (!$kn && $dashWait) echo $sk('kpis', 'card p-5 mb-6'); if ($kn): ?>
    <div class="dash-k k<?= $kn ?> grid gap-4 mb-6" data-w="kpis">
      <?php foreach ($kpis as [$l, $v, $extra, $href]): ?>
        <a href="<?= e($href) ?>" class="card p-5 hover:border-brand-300 hover:shadow-md hover:shadow-ink-900/5 hover:-translate-y-0.5 transition">
          <div class="text-sm text-ink-500"><?= e($l) ?></div>
          <div class="flex flex-wrap items-end justify-between gap-2 mt-3">
            <div class="text-3xl font-semibold text-ink-900 tabular-nums" data-count="<?= (int)$v ?>"><?= e(number_format((int)$v)) ?></div>
            <?= $extra ?>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?= home_pulse_html($go) ?>
    <?= hs_card() ?>

    <?php if (module_enabled('crm') && can('crm.view') && function_exists('crm_my_day')): $md = crm_my_day((int)(current_user()['id'] ?? 0), can('crm.manage')); if ($md['due'] || $md['new'] || $md['meet']): ?>
    <div class="card p-5 mb-6" data-w="myday">
      <div class="flex flex-wrap items-center gap-3 mb-3"><b class="text-ink-900"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 17a5 5 0 100-10 5 5 0 000 10zM12 1v2M12 21v2M4.2 4.2l1.4 1.4M18.4 18.4l1.4 1.4M1 12h2M21 12h2M4.2 19.8l1.4-1.4M18.4 5.6l1.4-1.4"/></svg> <?= e(t('شغلك النهارده في العملاء')) ?></b>
        <a class="btn-primary ms-auto" href="<?= e(url('prospects', ['queue' => 1])) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4l13 8-13 8z"/></svg> <?= e(t('ابدأ شغل النهارده')) ?></a></div>
      <div class="ui-kpis"><div class="ui-kpi ui-st<?= $md['over'] ? ' ix-bad' : '' ?>"><b><?= (int)$md['due'] ?></b><span><?= e(t('مستحقين')) ?><?php if ($md['over']): ?> (<?= e(t('%s متأخرين', (int)$md['over'])) ?>)<?php endif; ?></span></div><div class="ui-kpi ui-st"><b><?= (int)$md['new'] ?></b><span><?= e(t('جداد النهارده')) ?></span></div><div class="ui-kpi ui-st"><b><?= count($md['meet']) ?></b><span><?= e(t('اجتماعات')) ?></span></div></div>
      <div class="grid md:grid-cols-2 gap-4">
        <div><div class="text-[11px] text-ink-500 mb-1"><?= e(t('ابدأ بدول (الأهم الأول)')) ?></div><div class="divide-y divide-ink-100">
          <?php foreach ($md['top'] as $x): ?><a href="<?= e(url('prospects', ['lead' => $x['id']])) ?>" class="flex items-center gap-2 py-1.5 text-sm hover:bg-ink-50 rounded px-1"><span class="w-6 text-center text-[11px] font-bold rounded-full <?= $x['score'] >= 60 ? 'bg-lime-500 text-white' : 'bg-ink-100 text-ink-600' ?>"><?= (int)$x['score'] ?></span><span class="font-medium text-ink-900 truncate"><?= e($x['name']) ?></span><span class="text-[11px] truncate flex-1 <?= $x['over'] ? 'text-red-600' : 'text-ink-500' ?>"><?= e($x['note']) ?></span></a><?php endforeach; ?>
          <?php if (!$md['top']): ?><p class="text-xs text-ink-400 py-2"><?= e(trim(preg_replace('/\s*👏$/u', '', t('مفيش متابعات مستحقة 👏')))) ?></p><?php endif; ?></div></div>
        <div><div class="text-[11px] text-ink-500 mb-1"><?= e(t('اجتماعات النهارده')) ?></div>
          <?php foreach ($md['meet'] as $mt): ?><a href="<?= e(url('prospects', ['lead' => (int)$mt['id']])) ?>" class="flex items-center gap-2 py-1.5 text-sm hover:bg-ink-50 rounded px-1"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6a1 1 0 011-1h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1zM4 10h16M8 3v4M16 3v4"/></svg> <b><?= e(fmt_date($mt['start_at'], 'h:i A')) ?></b> <span class="truncate"><?= e($mt['name']) ?></span></a><?php endforeach; ?>
          <?php if (!$md['meet']): ?><p class="text-xs text-ink-400 py-2"><?= e(t('مفيش اجتماعات النهارده.')) ?></p><?php endif; ?></div>
      </div>
    </div>
    <?php endif; endif; ?>
        <div class="grid lg:grid-cols-3 gap-4 items-start" id="dash-grid">
      <!-- مستني رد -->
      <?php if ($dashWait && $d['convs'] === null && can('inbox.reply')) echo $sk('inbox', 'card p-5 lg:col-span-2'); ?>
      <?php if ($d['convs'] !== null): ?>
      <div class="card lg:col-span-2 flex flex-col" data-w="inbox">
        <div class="px-5 py-4 flex items-center justify-between">
          <b class="text-ink-900"><?= e($unread || !$convs ? t('محادثات مستنية رد') : t('أحدث المحادثات')) ?></b>
          <a class="link text-sm" href="<?= e(url('inbox')) ?>"><?= e(t('عرض الكل')) ?></a>
        </div>
        <?php $show = $unread ?: array_slice($convs, 0, 5); foreach (array_slice($show, 0, 5) as $c): ?>
          <a href="<?= e(url('inbox', ['c' => $c['id'], 'a' => $c['accountId']])) ?>" class="flex items-center gap-3 px-5 py-3 border-t border-ink-100 hover:bg-ink-50 transition">
            <?= avatar_with_platform($c['participantPicture'] ?? null, $c['participantName'] ?? '', (string)($c['platform'] ?? ''), 'w-10 h-10') ?>
            <div class="flex-1 min-w-0">
              <div class="flex items-center gap-2"><span class="font-medium text-ink-900 truncate"><?= e($c['participantName'] ?? t('بدون اسم')) ?></span>
                <span class="dash-rel text-[11px] text-ink-400 whitespace-nowrap" data-at="<?= e((string)($c['updatedTime'] ?? '')) ?>"><?= e(fmt_date($c['updatedTime'] ?? null, 'd/m h:i A')) ?></span></div>
              <p class="text-sm text-ink-500 truncate"><?= e($c['lastMessage'] ?? '') ?></p>
            </div>
            <?php if (!empty($c['unreadCount'])): ?><span class="bg-red-600 text-white text-[11px] rounded-full px-2 py-0.5"><?= (int)$c['unreadCount'] ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
        <?php if (!$convs): ?><p class="px-5 pb-6 text-sm text-ink-500"><?= e(!empty($e['convs']) ? $e['convs'] : t('مفيش رسائل.')) ?></p><?php elseif (!$unread): ?>
          <p class="px-5 py-3 border-t border-ink-100 text-xs text-lime-700 flex items-center gap-1.5"><?= ui_icon('check', 'w-4 h-4') ?><?= e($convFull ? t('أحدث 30 محادثة كلها مقروءة') : t('كل الرسائل مقروءة')) ?></p><?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- الإعلانات -->
      <?php if (can('ads.view') && module_enabled('ads')): ?>
      <div class="card flex flex-col" data-w="ads" id="dash-ads">
        <div class="px-5 py-4 flex items-center justify-between">
          <b class="text-ink-900"><?= e(t('الإعلانات')) ?></b>
          <a class="link text-sm" href="<?= e(url('ads')) ?>"><?= e(t('الحملات')) ?></a>
        </div>
        <div id="dash-ads-body" class="px-5 pb-5 space-y-2 animate-pulse" aria-busy="true">
          <div class="grid grid-cols-3 gap-2"><div class="h-14 rounded-xl bg-ink-100"></div><div class="h-14 rounded-xl bg-ink-100"></div><div class="h-14 rounded-xl bg-ink-100"></div></div>
          <div class="h-10 rounded-xl bg-ink-100"></div>
        </div>
        <script>
        (function () {
          var b = document.getElementById('dash-ads-body'); if (!b || b.dataset.on) return; b.dataset.on = '1'; var box = document.getElementById('dash-ads'), wait = b.innerHTML, again = <?= json_encode('<button type="button" class="link" data-ads-again>' . e(t('إعادة المحاولة')) . '</button>', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
          box.addEventListener('click', function (e) { if (!e.target.closest('[data-ads-again]')) return; b.innerHTML = wait; b.className = 'px-5 pb-5 space-y-2 animate-pulse'; b.setAttribute('aria-busy', 'true'); load(); }); // البطاقة وحدها، لا الصفحة كلها
          function load() { fetch(<?= json_encode(url('dashboard', ['ajax' => 'ads'])) ?>, { credentials: 'same-origin' }).then(function (r) { if (!r.ok || r.redirected) throw 0; return r.text(); }).then(function (h) {
            if (!h.trim()) { box.remove(); return; }
            b.className = ''; b.removeAttribute('aria-busy'); b.innerHTML = h;
          }).catch(function () { b.className = 'px-5 pb-5 text-sm text-ink-500'; b.removeAttribute('aria-busy'); b.innerHTML = <?= json_encode(e(t('تعذّر تحميل أرقام الإعلانات الآن.')), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?> + ' ' + again; }); }
          load();
        })();
        </script>
      </div>
      <?php endif; ?>

      <!-- الجاي -->
      <?php if ($dashWait && $d['scheduled'] === null && can('posts.view')) echo $sk('upcoming'); ?>
      <?php if ($d['scheduled'] !== null): ?>
      <div class="card flex flex-col" data-w="upcoming">
        <div class="px-5 py-4 flex items-center justify-between">
          <b class="text-ink-900"><?= e(t('المنشورات القادمة')) ?></b>
          <a class="link text-sm" href="<?= e(url('posts', ['view' => 'cal'])) ?>"><?= e(t('التقويم')) ?></a>
        </div>
        <div class="px-5 pb-5">
          <?php foreach ($scheduled as $i => $p): ?>
            <a href="<?= e(url('post_edit', ['id' => $p['_id']])) ?>" class="relative flex gap-3 ps-1 pb-4 group">
              <span class="flex flex-col items-center">
                <span class="w-2.5 h-2.5 rounded-full bg-brand-600 ring-4 ring-brand-50 mt-1.5"></span>
                <?php if ($i < count($scheduled) - 1): ?><span class="w-px flex-1 bg-ink-200 mt-1"></span><?php endif; ?>
              </span>
              <span class="flex-1 min-w-0">
                <span class="block text-xs text-ink-500"><?= e(dash_day($p['scheduledFor'] ?? null, true)) ?></span>
                <span class="block text-sm text-ink-800 line-clamp-2 group-hover:text-brand-700"><?= ($p['content'] ?? '') !== '' ? e(mb_substr((string)$p['content'], 0, 140)) : '<span class="text-ink-400">' . e(t('(بدون نص)')) . '</span>' ?></span>
                <span class="flex gap-1 mt-1.5"><?php foreach (array_slice($p['platforms'] ?? [], 0, 5) as $pl) echo platform_icon((string)($pl['platform'] ?? ''), 'w-4 h-4'); ?></span>
              </span>
            </a>
          <?php endforeach; ?>
          <?php if (!$scheduled): ?>
            <div class="text-center py-6">
              <p class="text-sm text-ink-500 mb-3"><?= e(t('مفيش منشورات مجدولة.')) ?></p>
              <?php if (can('posts.create')): ?><a href="<?= e(url('compose')) ?>" class="btn-ghost text-sm"><?= e(t('جدول منشور')) ?></a><?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- آخر التعليقات -->
      <?php if ($dashWait && $wantCm && $d['comments'] === null) echo $sk('comments'); ?>
      <?php if (can('comments.reply') && $z && ($d['comments'] !== null || !$wantCm)): ?>
      <div class="card" data-w="comments">
        <div class="px-5 py-4 flex items-center justify-between">
          <b class="text-ink-900"><?= e(t('منشورات عليها تعليقات')) ?></b>
          <a class="link text-sm" href="<?= e(url('comments')) ?>"><?= e(t('عرض الكل')) ?></a>
        </div>
        <?php foreach ((array)$d['comments'] as $p): ?>
          <a href="<?= e(url('comments', ['post' => $p['id'], 'a' => $p['accountId']])) ?>" class="flex items-center gap-3 px-5 py-3 border-t border-ink-100 hover:bg-ink-50 transition">
            <span class="relative shrink-0">
              <?php if (!empty($p['picture'])): ?><img src="<?= e($p['picture']) ?>" class="w-10 h-10 rounded-lg object-cover bg-ink-100" loading="lazy" referrerpolicy="no-referrer" alt=""><?php else: ?><span class="w-10 h-10 rounded-lg bg-ink-100 block"></span><?php endif; ?>
              <span class="absolute -bottom-1 -end-1"><?= platform_icon((string)($p['platform'] ?? ''), 'w-4 h-4', 'badge') ?></span>
            </span>
            <span class="flex-1 min-w-0 text-sm text-ink-700 line-clamp-1"><?= ($p['content'] ?? '') !== '' ? e(mb_substr((string)$p['content'], 0, 80)) : e(t('(منشور بدون نص)')) ?></span>
            <span class="badge"><?= (int)($p['commentCount'] ?? 0) ?></span>
          </a>
        <?php endforeach; ?>
        <?php if (!$d['comments']): ?><p class="px-5 pb-5 text-sm text-ink-500"><?= e($wantCm ? t('مفيش منشورات عليها تعليقات.') : t('تُحمّل التعليقات بعد إظهار هذا القسم وإنهاء التخصيص.')) ?></p><?php endif; ?>
      </div>
      <?php endif; ?>

      <!-- الحسابات -->
      <?php if ($dashWait && $d['accounts'] === null && can('accounts.view')) echo $sk('accounts'); ?>
      <?php if ($d['accounts'] !== null && $accounts): ?>
      <div class="card" data-w="accounts">
        <div class="px-5 py-4 flex items-center justify-between">
          <b class="text-ink-900"><?= e(t('الحسابات المربوطة')) ?></b>
          <a class="link text-sm" href="<?= e(url('accounts')) ?>"><?= e(t('إدارة')) ?></a>
        </div>
        <?php foreach (array_slice($accounts, 0, 6) as $a): $isBad = in_array($a, $bad, true); ?>
          <div class="flex items-center gap-3 px-5 py-2.5 border-t border-ink-100">
            <?= avatar_with_platform(acc_pic($a), (string)($a['displayName'] ?? ''), (string)$a['platform'], 'w-8 h-8') ?>
            <span class="flex-1 min-w-0 text-sm text-ink-800 truncate"><?= e(trim($a['displayName'] ?? $a['username'] ?? '')) ?></span>
            <span class="w-2 h-2 rounded-full <?= $isBad ? 'bg-red-500' : 'bg-lime-500' ?>" title="<?= e($isBad ? t('محتاج إعادة ربط') : t('شغال')) ?>"></span>
          </div>
        <?php endforeach; ?>
        <?php if (count($accounts) > 6): ?><a href="<?= e(url('accounts')) ?>" class="block px-5 py-3 border-t border-ink-100 text-xs link"><?= e(t('حسابات أخرى: %s', count($accounts) - 6)) ?></a><?php endif; ?>
      </div>
      <?php endif; ?>

      <?= $go('tenders') !== '' ? home_tenders_html() : '' ?>
      <div class="card" data-w="last" id="home-last" hidden><div class="px-5 py-4"><b class="text-ink-900"><?= e(t('آخر ما عملت عليه')) ?></b></div></div>

      <!-- نشاط الفريق -->
      <div class="card" data-w="activity">
        <div class="px-5 py-4 flex items-center justify-between"><b class="text-ink-900"><?= e(t('نشاط الفريق')) ?></b><?php if (can('team.manage')): ?><a class="link text-sm" href="<?= e(url('team')) ?>#sec"><?= e(t('سجل تغييرات الفريق')) ?></a><?php endif; ?></div>
        <?php foreach ($activity as $a): ?>
          <div class="flex items-start gap-3 px-5 py-2.5 border-t border-ink-100 text-sm">
            <?= avatar(null, (string)($a['name'] ?? '?'), 'w-7 h-7') ?>
            <div class="flex-1 min-w-0">
              <span class="text-ink-800"><b class="font-medium"><?= e($a['name'] ?? (empty($a['user_id']) ? t('النظام') : t('عضو سابق'))) ?></b> <?= e(dash_action((string)$a['action'])) ?><?php if (($a['n'] ?? 1) > 1): ?> <span class="ms-1 rounded-md bg-ink-100 text-ink-600 px-1.5 py-0.5 text-[10px] tabular-nums">×<?= (int)$a['n'] ?></span><?php endif; ?></span>
              <span class="dash-rel block text-[11px] text-ink-400" data-ago="<?= (int)($a['ago'] ?? 0) ?>"><?= e(fmt_date((string)$a['created_at'], 'd/m h:i A')) ?></span>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if (!$activity): ?><p class="px-5 pb-5 text-sm text-ink-500"><?= e(t('مفيش نشاط لسه.')) ?></p><?php endif; ?>
      </div>
    </div>
    <?php
    // رحلة المنصة: حالة كل مرحلة بأرقام حقيقية، والمرحلة الأضعف هي "الخطوة الجاية"
    $wid0 = (int)ws('id'); $J = [];
    $kbS = function_exists('kb_schema') ? kb_schema() : []; $kbD = function_exists('kb_get') ? kb_get($wid0) : []; $kbN = 0; foreach ($kbS as $k => $sd) if (!empty($kbD[$k]) && kb_filled((array)$kbD[$k], (string)($sd['type'] ?? 'fields'))) $kbN++;
    $kbP = $kbS ? (int)round($kbN / count($kbS) * 100) : 0; $accN = is_array($d['accounts']) ? count($d['accounts']) : ($z ? null : 0); // مفيش ربط = مفيش حسابات
    $J[] = ['🏢', t('شركتك'), $kbP . '%', t('ملف الشركة مكتمل'), $kbP >= 60 && $accN !== 0, $kbP < 60 ? t('كمّل ملف الشركة') : ($accN === 0 ? t('اربط حساباتك') : t('راجع الملف')), $kbP < 60 || $accN !== 0 ? $go('knowledge') : $go('accounts')];
    $alN = (function_exists('alerts_unseen_count') && module_enabled('analytics') && can('analytics.view')) ? alerts_unseen_count($wid0) : 0;
    if ($go('analytics') !== '') $J[] = ['📈', t('التنبيهات والأداء'), (string)$alN, t('تنبيه جديد'), $alN === 0, $alN ? t('شوف التنبيهات') : t('افتح التحليلات'), $alN ? $go('alerts') : $go('analytics')];
    $wk = 0; foreach ((array)($d['scheduled']['posts'] ?? []) as $sp) { $tt = strtotime((string)($sp['scheduledFor'] ?? '')); if ($tt && $tt > time() && $tt < time() + 7 * 86400) $wk++; }
    $wkMore = $schMore && $lastP < time() + 7 * 86400;
    if (can('posts.view')) $J[] = ['✍️', t('المحتوى'), $d['scheduled'] === null ? '-' : $wk . ($wkMore ? '+' : ''), $d['scheduled'] === null ? (!$z ? t('اربط خدمة النشر لعرضه') : ($dashWait ? t('جارٍ التحميل…') : t('تعذر جلب المنشورات الآن'))) : t('منشور في 7 أيام'), $wk >= 3, $wk >= 3 ? t('شوف التقويم') : t('جدول منشورات'), $wk >= 3 ? $go('posts', ['view' => 'cal']) : $go('compose')];
    $crmOn = module_enabled('crm') && can('crm.view'); $newL = $dueL = $wonL = $overL = 0;
    if ($crmOn) { try { $q0 = db()->prepare("SELECT SUM(created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)), SUM(next_at IS NOT NULL AND next_at < ? AND stage NOT IN ('won','lost')), SUM(next_at < NOW() AND stage NOT IN ('won','lost')) FROM crm_leads WHERE workspace_id = ?" . (can('crm.manage') ? '' : ' AND (owner_id = ' . (int)current_user()['id'] . crm_free_sql('owner_id') . ')')); $dbz = new DateTimeZone(date_default_timezone_get()); $q0->execute([(new DateTime('tomorrow', $tz))->setTimezone($dbz)->format('Y-m-d H:i:s'), $wid0]); [$newL, $dueL, $overL] = array_map('intval', $q0->fetch(PDO::FETCH_NUM)); $wonL = count(crm_sales($wid0, (new DateTime('first day of this month 00:00', $tz))->setTimezone($dbz)->format('Y-m-d H:i:s'), date('Y-m-d H:i:s', time() + 60), can('crm.manage') ? null : (int)current_user()['id'], true)); } catch (Throwable $x) {} }
    if ($crmOn) {
      $J[] = ['🧲', t('جمع العملاء'), (string)$newL, t('عميل جديد في 7 أيام'), $newL >= 3, $newL >= 3 ? t('شوف مصادرهم') : t('اعمل فورم أو صفحة هبوط'), $newL >= 3 ? $go('crm_reports') : $go('crm_capture')];
      $J[] = ['🤝', t('المبيعات'), (string)$dueL, t('متابعة مستحقة'), $dueL === 0, $dueL ? t('ابدأ المتابعات') : t('افتح العملاء'), $go('prospects', $dueL ? ['stat' => 'due'] : [])];
    }
    // الخطوة التالية بالأهمية: ما هو معطل، ثم عميل ينتظر، ثم الرسائل، ثم التنبيهات، ثم المحتوى، ثم أول مرحلة ناقصة
    $next = null;
    foreach ([
        [count($bad), t('أعد ربط الحسابات المفصولة: %s', count($bad)), $go('accounts')],
        [$overL, t('تابع العملاء المتأخرين: %s', $overL), $go('prospects', ['stat' => 'due'])],
        [$unreadTotal, t('رد على الرسائل غير المقروءة: %s', $unreadTotal), $go('inbox')],
        [$alN, t('راجع التنبيهات الجديدة: %s', $alN), $go('alerts')],
        [is_array($d['scheduled']) && $wk < 3 && can('posts.create') ? 1 : 0, t('جدول منشورات'), $go('compose')],
    ] as [$n0, $l0, $u0]) if ($n0 && $u0 !== '') { $next = [$l0, $u0]; break; }
    if (!$next) foreach ($J as $x) if (!$x[4] && $x[6] !== '') { $next = [$x[5], $x[6]]; break; }
    $nextI = null; if ($next) foreach ($J as $i => $x) if (!$x[4] && $x[6] !== '' && $x[6] === $next[1]) { $nextI = $i; break; }
    ?>
    <div class="card p-4 mt-6" data-w="journey">
      <div class="flex items-center gap-2 mb-3"><b class="text-sm text-ink-900"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21a9 9 0 100-18 9 9 0 000 18zM12 17a5 5 0 100-10 5 5 0 000 10zM12 13a1 1 0 100-2 1 1 0 000 2z"/></svg> <?= e(t('رحلة شركتك')) ?></b>
        <?php if ($next): ?><span class="text-xs text-ink-500"><?= e(t('الخطوة الجاية:')) ?></span><a href="<?= e($next[1]) ?>" class="text-xs font-semibold text-brand-700 hover:underline"><?= e($next[0]) ?></a><?php elseif (!array_filter($J, function ($x) { return !$x[4]; })): ?><span class="text-xs text-lime-700">✓ <?= e(t('كل المراحل ماشية كويس')) ?></span><?php endif; ?>
        <?php if ($crmOn && $wonL): ?><span class="ms-auto text-xs rounded-full bg-lime-50 text-lime-800 border border-lime-200 px-2 py-0.5"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 4h8v5a4 4 0 01-8 0zM8 6H5a3 3 0 003 4M16 6h3a3 3 0 01-3 4M12 13v4M8 21h8M9 17h6"/></svg> <?= e(t('صفقات أُغلقت هذا الشهر: %s', $wonL)) ?></span><?php endif; ?></div>
      <div class="grid grid-cols-2 sm:grid-cols-3 <?= [2 => "lg:grid-cols-2", 3 => "lg:grid-cols-3", 4 => "lg:grid-cols-4", 5 => "lg:grid-cols-5"][count($J)] ?? "lg:grid-cols-5" ?> gap-2">
        <?php foreach ($J as $i => $x): $nx = $i === $nextI; ?>
          <<?= $x[6] !== '' ? 'a href="' . e($x[6]) . '"' : 'div' ?> class="group relative rounded-xl border p-3 transition hover:-translate-y-0.5 hover:shadow-md <?= $nx ? 'border-brand-300 bg-brand-50 ring-2 ring-brand-500/20' : ($x[4] ? 'border-lime-200 bg-lime-50/40' : 'border-ink-200 bg-white') ?>">
            <div class="flex items-center gap-1.5 text-[11px] text-ink-500"><span class="w-5 h-5 rounded-full grid place-items-center text-[10px] font-bold <?= $x[4] ? 'bg-lime-500 text-white' : 'bg-ink-200 text-ink-600' ?>"><?= $x[4] ? '✓' : $i + 1 ?></span><?= e($x[1]) ?></div>
            <div class="mt-1.5 flex items-baseline gap-1"><span class="text-2xl font-bold text-ink-900"><?= e($x[2]) ?></span><span class="text-[11px] text-ink-500 leading-tight"><?= e($x[3]) ?></span></div>
            <div class="mt-1 text-[11px] font-medium <?= $nx ? 'text-brand-700' : 'text-ink-400 group-hover:text-brand-700' ?>"><?= $x[6] !== '' ? e($x[5]) . ' ' . (is_rtl() ? '←' : '→') : '' ?></div>
          </<?= $x[6] !== '' ? 'a' : 'div' ?>>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if ($steps && $suSkip && $stepsDone < count($steps)): ?><form method="post" data-no-ajax class="mt-4"><?= csrf_field() ?><input type="hidden" name="setup" value="show"><button class="link text-sm"><?= e(t('إظهار خطوات الإعداد (أُنجز %s من %s)', $stepsDone, count($steps))) ?></button></form><?php endif; ?>

    <script>window.DSX = <?= json_encode(['fill' => $dashWait ? url('dashboard', ['ajax' => 'fill']) : '', 'home' => url('dashboard'), 'fillMsg' => t('جارٍ تحديث البيانات…'), 'fillErr' => t('تعذّر تحديث البيانات الآن.'), 'again' => t('إعادة المحاولة'), 'uid' => (int)(current_user()['id'] ?? 0), 'lead' => can('crm.view') && !can('ads.view') && !can('posts.view') ? 'myday' : (can('ads.view') && !can('crm.view') && !can('posts.view') ? 'ads' : (can('posts.view') && !can('crm.view') && !can('ads.view') ? 'brief' : '')), 'ws' => (int)ws('id'), 'lay' => $lay, 'cm' => $wantCm, 'layUrl' => url('dashboard', ['ajax' => 'layout']), 'csrf' => csrf_token(), 'hidN' => t('أقسام مخفية: %s'), 'show' => t('إظهارها'), 'saveErr' => t('تعذر حفظ التخصيص. تحقق من الاتصال ثم حاول.'), 'tzOff' => (new DateTime('now', $tz))->getOffset(),
      'past' => t('من %s'), 'min' => t('%s دقيقة'), 'hr' => t('%s ساعة'), 'day' => t('%s يوم'), 'ar' => lang() === 'ar', 'up' => t('تحريك لأعلى'), 'down' => t('تحريك لأسفل'), 'now' => t('دلوقتي'), 'hideS' => t('إخفاء: %s'), 'showS' => t('إظهار: %s'), 'foldS' => t('طيّ أو فتح: %s'),
      'edit' => t('تخصيص'), 'done' => t('تم'), 'reset' => t('رجّع الترتيب الأصلي'), 'hint' => t('اضغط العين لإخفاء أو إظهار أي قسم. رتّب البطاقات السفلية بالسحب أو بأزرار الأسهم.'),
      'kinds' => ['lead' => t('عميل'), 'camp' => t('حملة'), 'tender' => t('منافسة'), 'form' => t('نموذج'), 'plan' => t('خطة محتوى')], 'todoUrl' => url('dashboard', ['ajax' => 'todo']), 'hid' => t('أُخفي البند.'), 'tmr' => t('سيعود غدًا.'), 'undo' => t('تراجع'), 'more' => t('عرض الباقي (%s)'),
      'names' => ['pulse' => t('أسبوعك وأهدافك'), 'sales' => t('المبيعات والتوقع'), 'tenders' => t('منافسات تناسبك'), 'last' => t('آخر ما عملت عليه'), 'todo' => t('ما يحتاجك الآن'), 'aiteam' => t('فريق الوكلاء'), 'journey' => t('رحلة شركتك'), 'myday' => t('شغلك النهارده في العملاء'), 'ads' => t('الإعلانات'), 'brief' => t('النهارده'), 'kpis' => t('الأرقام'), 'inbox' => t('محادثات مستنية رد'), 'upcoming' => t('المنشورات القادمة'), 'comments' => t('منشورات عليها تعليقات'), 'accounts' => t('الحسابات المربوطة'), 'activity' => t('نشاط الفريق')], 'hidden' => t('مخفي')], JSON_UNESCAPED_UNICODE) ?>;</script>
    <script src="assets/dashboard.js?v=<?= asset_v('assets/dashboard.js') ?>"></script>
    <?php
}, ['hideTitle' => true, 'full' => true]);
