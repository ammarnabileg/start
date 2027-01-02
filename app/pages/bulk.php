<?php
/** رفع المنشورات بالجملة: جدول يُراجَع ثم يُفحص أو يُنشأ على دفعات. الطلبات في app/partials/bulk_ajax.php */
$err = null;
$z = zernio_or_null($err);
$fxd = getenv('UI_FIXTURES');
require __DIR__ . '/../partials/bulk_ajax.php';

$bkLangs = ['eg' => 'العامية المصرية', 'msa' => 'العربية الفصحى المبسطة', 'gulf' => 'اللهجة الخليجية', 'en' => 'English'];
$bkLang = lang() !== 'ar' ? 'en' : (ws_country() === 'EG' ? 'eg' : (in_array(ws_country(), ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'], true) ? 'gulf' : 'msa')); // لغة النص المقترحة من دولة الشركة

/* كتابة منشورات بالذكاء الاصطناعي - بترجع نصوص بس، والمستخدم بيراجعها في الجدول قبل أي رفع */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'gen') {
    header('Content-Type: application/json; charset=utf-8');
    if (!can('ai.use')) { http_response_code(403); echo json_encode(['ok' => false, 'error' => t('ليست لديك صلاحية استخدام الذكاء الاصطناعي.')], JSON_UNESCAPED_UNICODE); exit; }
    $topic = trim(mb_substr(is_string($_POST['topic'] ?? null) ? $_POST['topic'] : '', 0, 1500));
    $n = max(1, min(30, (int)($_POST['count'] ?? 10)));
    $tones = ['normal' => 'ودود وطبيعي', 'formal' => 'رسمي ومحترف', 'fun' => 'خفيف ومرح', 'sales' => 'بيعي ومقنع مع دعوة واضحة لاتخاذ إجراء'];
    $tone = $tones[is_string($_POST['tone'] ?? null) ? $_POST['tone'] : ''] ?? $tones['normal'];
    $lng = $bkLangs[is_string($_POST['lang'] ?? null) ? $_POST['lang'] : ''] ?? $bkLangs[$bkLang];
    if ($topic === '') { http_response_code(422); echo json_encode(['ok' => false, 'error' => t('اكتب الموضوع أو الفكرة أولًا.')], JSON_UNESCAPED_UNICODE); exit; }
    $sys = 'BULK_POSTS_JSON. أنت كاتب محتوى سوشيال ميديا محترف. اكتب ' . $n . ' منشورات مختلفة عن الموضوع، كل واحد بزاوية مختلفة (معلومة، سؤال للجمهور، موقف يعرفه القارئ، نصيحة، شرح خدمة...)، دون تكرار الافتتاحية. لا تخترع قصة عميل ولا شهادة ولا خصمًا ولا سعرًا ولا رقمًا غير مذكور في معلومات الشركة أو في الطلب. '
        . 'اللغة: ' . $lng . '. الأسلوب: ' . $tone . '. ' . (!empty($_POST['emoji']) ? 'استخدم إيموجي باعتدال. ' : 'بدون إيموجي. ') . (!empty($_POST['tags']) ? 'اختم كل منشور بـ 2 إلى 4 هاشتاجات مناسبة. ' : 'بدون هاشتاجات. ')
        . 'كل منشور أقل من 600 حرف. أعد JSON فقط بالشكل {"posts":[{"text":"..."}]} بدون أي شرح.';
    try {
        $r = ai_chat([['role' => 'system', 'content' => $sys . ai_country_note()], ['role' => 'user', 'content' => $topic]], min(9000, 300 + $n * 300), 'compose');
        $txt = (string)$r['text'];
        if (preg_match('/\{.*\}/s', $txt, $m)) $txt = $m[0];
        $j = json_decode($txt, true);
        $posts = [];
        foreach ((array)($j['posts'] ?? []) as $p) { $t = trim((string)(is_array($p) ? ($p['text'] ?? '') : $p)); if ($t !== '') $posts[] = mb_substr($t, 0, 3000); }
        if (!$posts) throw new RuntimeException(t('لم يصل الرد بالشكل المتوقع. حاول مرة أخرى.'));
        log_activity('ai.bulk_posts', count($posts) . ' ' . mb_substr($topic, 0, 60));
        echo json_encode(['ok' => true, 'posts' => array_slice($posts, 0, $n)], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $ex) {
        http_response_code(502); echo json_encode(['ok' => false, 'error' => $bkErrMsg($ex)], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* نص لكل صورة/سطر بالذكاء الاصطناعي (دفعات لحد 20) - بيرجع النصوص بس */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'caption') {
    header('Content-Type: application/json; charset=utf-8');
    if (!can('ai.use')) { http_response_code(403); echo json_encode(['ok' => false, 'error' => t('ليست لديك صلاحية استخدام الذكاء الاصطناعي.')], JSON_UNESCAPED_UNICODE); exit; }
    $vision = !empty($_POST['vision']);
    $items = array_slice((array)json_decode(is_string($_POST['items'] ?? null) ? $_POST['items'] : '[]', true), 0, $vision ? 5 : 20);
    $wid = (int)ws('id');
    $brief = trim(mb_substr(is_string($_POST['brief'] ?? null) ? $_POST['brief'] : '', 0, 800));
    $lng = $bkLangs[is_string($_POST['lang'] ?? null) ? $_POST['lang'] : ''] ?? $bkLangs[$bkLang];
    $lines = [];
    $items = array_values(array_filter($items, 'is_array'));
    foreach ($items as $k => $it) $lines[] = ($k + 1) . '. ' . mb_substr(trim((string)($it['hint'] ?? '')), 0, 300);
    if (!$lines) { http_response_code(422); echo json_encode(['ok' => false, 'error' => t('لا توجد أسطر.')], JSON_UNESCAPED_UNICODE); exit; }
    // الصور نفسها (لما المستخدم يختار إن الذكاء الاصطناعي يشوفها): من المكتبة كملف مصغر، أو رابط عام
    $content = [];
    $libIds = [];
    if ($vision) {
        foreach ($items as $k => $it) {
            $part = null;
            $lid = (int)($it['lib'] ?? 0);
            if ($lid && ($mr = media_get($wid, $lid)) && media_kind((string)$mr['mime']) === 'image') {
                $pth = media_thumb_path($wid, $mr);
                if (is_file($pth) && filesize($pth) <= 4 * 1048576) {
                    $mime = media_thumb_mime($pth, $mr);
                    $part = ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $mime . ';base64,' . base64_encode((string)file_get_contents($pth))]];
                    $libIds[$k] = $lid;
                }
            } elseif (preg_match('#^https://\S+\.(jpe?g|png|webp|gif)(\?\S*)?$#i', (string)($it['url'] ?? ''))) {
                $part = ['type' => 'image_url', 'image_url' => ['url' => (string)$it['url']]];
            }
            if ($part) { $content[] = ['type' => 'text', 'text' => 'صورة العنصر رقم ' . ($k + 1) . ':']; $content[] = $part; }
        }
    }
    $sys = 'BULK_CAPTIONS_JSON. أنت كاتب محتوى سوشيال ميديا. لكل عنصر مرقم في الرسالة (وصف صورة أو اسم ملف أو فكرة) اكتب منشورًا واحدًا مناسبًا له، مختلفًا عن الباقي في البداية والزاوية. '
        . ($content ? 'مرفق صور بعض العناصر: اكتب عمّا يظهر في الصورة فعلًا (المنتج، الألوان، المكان، الناس)، ولا تخترع أسماء أو أسعارًا أو عروضًا غير مكتوبة. وأعد أيضًا "desc": جملة قصيرة بالعربية تصف الصورة. ' : '')
        . 'اللغة: ' . $lng . '. استخدم إيموجي باعتدال واختم بـ 2 أو 3 هاشتاجات. كل منشور أقل من 400 حرف. '
        . ($brief !== '' ? 'معلومات عامة عن الحملة: ' . $brief . '. ' : '')
        . 'أعد JSON فقط بالشكل {"posts":[{"n":1,"text":"..."' . ($content ? ',"desc":"..."' : '') . '}]} بنفس عدد العناصر وبنفس الترقيم.';
    $userMsg = implode("\n", $lines);
    if ($content) $userMsg = array_merge([['type' => 'text', 'text' => $userMsg]], $content);
    try {
        $r = ai_chat([['role' => 'system', 'content' => $sys . ai_country_note()], ['role' => 'user', 'content' => $userMsg]], min(3800, 200 + count($lines) * ($content ? 220 : 140)), 'compose');
        $txt = (string)$r['text'];
        if (preg_match('/\{.*\}/s', $txt, $m)) $txt = $m[0];
        $j = json_decode($txt, true);
        $out = [];
        foreach ((array)($j['posts'] ?? []) as $k => $pp) {
            $n = (int)($pp['n'] ?? ($k + 1)) - 1;
            $t = trim((string)($pp['text'] ?? ''));
            if ($t !== '' && isset($items[$n])) $out[] = ['i' => $items[$n]['i'] ?? $n, 'text' => mb_substr($t, 0, 3000)];
            // الوصف بيتحفظ في المكتبة (لو مفيش وصف قبل كده) عشان المرة الجاية يبقى ببلاش
            $dsc = trim((string)($pp['desc'] ?? ''));
            if ($dsc !== '' && isset($libIds[$n])) db()->prepare('UPDATE media_files SET ai_desc = ?, ai_at = COALESCE(ai_at, NOW()) WHERE workspace_id = ? AND id = ? AND (ai_desc IS NULL OR ai_desc = \'\')')->execute([mb_substr($dsc, 0, 500), $wid, $libIds[$n]]);
        }
        if (!$out) throw new RuntimeException(t('لم يصل الرد بالشكل المتوقع. حاول مرة أخرى.'));
        if ($content) log_activity('ai.bulk_vision', count($libIds) . ' images');
        echo json_encode(['ok' => true, 'posts' => $out, 'saw' => count(array_filter($content, function ($c) { return $c['type'] === 'image_url'; }))], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $ex) {
        http_response_code(502); echo json_encode(['ok' => false, 'error' => $bkErrMsg($ex)], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

/* حسابات العضو المسموحة في هذه الشركة وحدها (لا بقية بروفايلات المفتاح) */
$bkAcc = []; $accErr = '';
if ($fxd && is_file($fxd . '/bulk.json')) { foreach ((array)(json_decode((string)file_get_contents($fxd . '/bulk.json'), true)['profiles'] ?? []) as $p) foreach ((array)($p['accounts'] ?? []) as $a) $bkAcc[] = $a; }
elseif ($z) {
    try {
        if (method_exists($z, 'prefetch')) $z->prefetch([['/v1/accounts', ['profileId' => zernio_profile(), 'category' => 'social']], ['/v1/queue/slots', ['profileId' => (string)current_profile_id($z), 'all' => 'true']]]);
        foreach (acc_filter($z->accounts(zernio_profile())) as $a) {
            if (empty($a['platform']) || ($a['enabled'] ?? true) === false || !($a['isActive'] ?? true) || !empty($a['needsReconnection'])) continue;
            $bkAcc[] = ['id' => (string)$a['_id'], 'name' => (string)($a['displayName'] ?? $a['username'] ?? ''), 'user' => (string)($a['username'] ?? ''), 'pf' => strtolower((string)$a['platform'])];
        }
    } catch (Throwable $ex) { $accErr = $bkErrMsg($ex); }
}

if (isset($_GET['sample'])) {
    $d = new DateTime('tomorrow 10:00', new DateTimeZone(site_timezone()));
    $at = function (int $days, int $h) use ($d) { return (clone $d)->modify('+' . $days . ' day')->setTime($h, 0)->format('Y-m-d H:i'); };
    $nm = array_map(function ($a) { return $a['pf'] . ':' . ($a['user'] !== '' ? $a['user'] : $a['name']); }, array_slice($bkAcc, 0, 2)); // المنصة قبل الاسم: الاسم نفسه قد يتكرر على منصتين
    $first = $nm[0] ?? 'facebook:mypage'; $ar = lang() === 'ar';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bulk-template.csv"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    foreach ([
        ['post_content', 'accounts', 'schedule_time', 'media_urls', 'use_queue', 'is_draft'],
        [$ar ? 'صباح الخير! القائمة الجديدة متاحة اليوم 🎉' : 'Good morning! Our new menu is out today 🎉', $first, $at(0, 10), '', '', ''],
        [$ar ? 'عرض نهاية الأسبوع: خصم 20% على كل المنتجات' : 'Weekend offer: 20% off everything', implode('|', $nm ?: [$first]), $at(3, 18), '', '', ''],
        [$ar ? 'هذا المنشور يُحفظ مسودة لتراجعه لاحقًا' : 'This post is saved as a draft to review later', $first, '', '', '', 'true'],
    ] as $r) fputcsv($o, $r, ',', '"', '');
    exit;
}

$bqueues = [];
if ($fxd && is_file($fxd . '/queue.json')) $bqueues = (array)(json_decode((string)file_get_contents($fxd . '/queue.json'), true)['queues'] ?? []);
elseif ($z) { try { $bqueues = pub_queues($z, current_profile_id($z)); } catch (Throwable $e) { $bqueues = []; } }
$bqueues = array_values(array_map(function ($q) { return ['id' => (string)$q['_id'], 'name' => (string)($q['name'] ?? ''), 'active' => !isset($q['active']) || !empty($q['active']), 'n' => count((array)($q['slots'] ?? []))]; }, $bqueues));
$best = [];
if ($fxd && is_file($fxd . '/bulk.json')) {
    $best = (array)(json_decode((string)file_get_contents($fxd . '/bulk.json'), true)['best'] ?? []);
} elseif ($z && function_exists('best_slots_local') && module_enabled('analytics')) {
    $ck = 'bulk_best_' . (int)ws('id');
    if (isset($_SESSION[$ck]) && $_SESSION[$ck]['t'] > time() - 3600) $best = $_SESSION[$ck]['d'];
    else { $bn = null; try { $best = best_slots_local($z, 7, null, $bn); } catch (Throwable $e) { $best = []; } if ($bn !== null) $_SESSION[$ck] = ['t' => time(), 'd' => $best]; } // فشل القراءة لا يُحفظ
}

render(t('رفع منشورات بالجملة'), 'bulk', function () use ($z, $bkAcc, $accErr, $best, $bqueues, $bkLang) {
    if (!$z && !getenv('UI_FIXTURES')) { no_api_box(); return; }
    $cols = [
        ['post_content', t('نص المنشور. اتركه فارغًا إن كان المنشور صورة فقط.'), false],
        ['accounts', t('الحسابات التي يُنشر عليها السطر، مفصولة بـ | مثل facebook:اسم الصفحة. ويمكنك اختيارها من «الأدوات» بعد فتح الملف، أو كتابة «الكل».'), true],
        ['schedule_time', t('موعد النشر مثل 2026-12-01 10:00، بتوقيت الشركة.'), false],
        ['publish_now', t('اكتب true للنشر فورًا.'), false],
        ['use_queue', t('اكتب true لوضعه في أقرب موعد فارغ في الطابور.'), false],
        ['is_draft', t('اكتب true لحفظه مسودة.'), false],
        ['media_urls', t('روابط الصور أو الفيديو تبدأ بـ https://، مفصولة بـ |.'), false],
        ['title', t('عنوان ليوتيوب وبنترست.'), false],
        ['tz', t('منطقة زمنية للسطر إن اختلفت عن توقيت الشركة (%s).', site_timezone()), false],
        ['platforms', t('بديل عن الحسابات: facebook|instagram تعني كل حساباتك على المنصتين.'), false],
        ['custom_content_<platform>', t('نص خاص بمنصة، مثل custom_content_facebook.'), false],
        ['schedule_time_<platform>', t('موعد خاص بمنصة، مثل schedule_time_facebook.'), false],
    ];
    $allAcc = $bkAcc; $allPl = array_values(array_unique(array_column($allAcc, 'pf')));
    $needAp = setting('post_approval_' . (int)ws('id'), '0') === '1' && !can('posts.manage');
    $icons = platform_icons();
    $plIcon = function (string $pl, string $cls = 'w-3.5 h-3.5') use ($icons) {
        if (!isset($icons[$pl])) return '';
        return '<svg viewBox="0 0 24 24" class="' . $cls . '" fill="' . e($icons[$pl][0]) . '" aria-hidden="true"><path d="' . e($icons[$pl][1]) . '"/></svg>';
    };
    $steps = [t('جهّز المنشورات'), t('راجع وعدّل'), t('افحص وارفع')];
    ?>
    <div class="ui-head"><div class="min-w-0"><h1><?= e(t('رفع منشورات بالجملة')) ?></h1><p><?= e(t('كل سطر منشور. تراجعها في جدول وتعدّلها، ولا يُرسل شيء قبل أن تضغط «ابدأ». الأوقات بتوقيت %s.', site_timezone())) ?></p></div>
      <a class="btn-ghost" href="<?= e(url('posts')) ?>"><?= e(t('كل المنشورات')) ?></a></div>
    <?php if ($accErr !== ''): ?><div class="mb-4 rounded-xl border border-red-200 bg-red-50 text-red-700 text-sm p-3" role="alert"><?= e(t('تعذّر جلب حساباتك، فلا يمكن الرفع الآن: %s', $accErr)) ?> <a class="link" href="<?= e(url('bulk')) ?>"><?= e(t('أعد المحاولة')) ?></a></div>
    <?php elseif (!$bkAcc): ?><div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-sm p-3" role="status"><?= e(t('لا توجد حسابات متاحة لك. اربط حسابًا أو اطلب الصلاحية من مالك الشركة.')) ?> <?php if (can('accounts.view')): ?><a class="link" href="<?= e(url('accounts')) ?>"><?= e(t('الحسابات المربوطة')) ?></a><?php endif; ?></div><?php endif; ?>
    <?php if ($needAp): ?><div class="mb-4 rounded-xl border border-sky-200 bg-sky-50 text-sky-900 text-sm p-3" role="status"><?= e(t('شركتك تشترط موافقة المدير: تُرسل منشوراتك إلى صفحة «الموافقات» ولا تُنشر قبل قبولها.')) ?></div><?php endif; ?>
    <ol id="bk-steps" class="flex items-center gap-2 mb-5 text-sm" aria-label="<?= e(t('الخطوات')) ?>">
      <?php foreach ($steps as $i => $st): ?>
        <li class="bk-step flex items-center gap-2 <?= $i ? 'text-ink-500' : 'text-brand-700 font-semibold' ?>"<?= $i ? '' : ' aria-current="step"' ?> data-s="<?= $i + 1 ?>">
          <span class="bk-dot w-7 h-7 rounded-full grid place-items-center text-xs font-bold border <?= $i ? 'border-ink-200 bg-white' : 'border-brand-600 bg-brand-600 text-white' ?>"><?= $i + 1 ?></span>
          <span class="hidden sm:inline"><?= e($st) ?></span>
        </li>
        <?php if ($i < 2): ?><li class="flex-1 h-px bg-ink-200 min-w-4" aria-hidden="true"></li><?php endif; ?>
      <?php endforeach; ?>
    </ol>

    <div class="grid lg:grid-cols-3 gap-6">
      <div class="lg:col-span-2 space-y-5 min-w-0">
        <form method="post" enctype="multipart/form-data" class="space-y-5" id="bk-form">
          <?= csrf_field() ?>

          <!-- 1) البداية -->
          <section id="bk-start" class="card p-5">
            <h2 class="font-bold text-ink-900"><?= e(t('هتجيب المنشورات منين؟')) ?></h2>
            <p class="text-sm text-ink-500 mt-1"><?= e(t('كل سطر = منشور. هتشوفهم في جدول وتعدّل قبل ما أي حاجة تتبعت.')) ?></p>
            <div id="bk-draft" class="hidden mt-4 rounded-xl border border-brand-200 bg-brand-50/60 p-3 flex flex-wrap items-center gap-2 text-sm">
              <span><?= ui_icon('check', 'w-4 h-4 inline-block align-[-3px]') ?> <span id="bk-draft-t"></span></span>
              <button type="button" id="bk-draft-go" class="btn-primary !py-1 text-xs ms-auto"><?= e(t('كمّل')) ?></button>
              <button type="button" id="bk-draft-x" class="btn-ghost !py-1 text-xs"><?= e(t('امسحه')) ?></button>
            </div>
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3 mt-4 adx-src">
              <label id="bk-drop" class="group flex flex-col items-center text-center gap-2 rounded-2xl border-2 border-dashed border-ink-200 hover:border-brand-400 hover:bg-brand-50/40 p-5 cursor-pointer transition focus-within:ring-2 ring-brand-300">
                <span class="w-11 h-11 rounded-xl bg-brand-50 text-brand-600 grid place-items-center text-xl group-hover:scale-110 transition"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20V8M7 13l5-5 5 5M4 4h16"/></svg></span>
                <span class="font-semibold text-ink-900" id="bk-fn"><?= e(t('ارفع ملف')) ?></span>
                <span class="text-xs text-ink-500"><?= e(t('CSV من Excel أو Google Sheets، أو اسحبه هنا')) ?></span>
                <input type="file" name="csv" id="bk-file" accept=".csv,.tsv,.txt,text/csv" aria-describedby="bk-ferr" class="sr-only">
              </label>
              <button type="button" id="bk-paste-btn" class="group flex flex-col items-center text-center gap-2 rounded-2xl border-2 border-ink-200 hover:border-brand-400 hover:bg-brand-50/40 p-5 transition">
                <span class="w-11 h-11 rounded-xl bg-lime-50 text-lime-700 grid place-items-center text-xl group-hover:scale-110 transition"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 8h11v12H8zM5 16V4h11"/></svg></span>
                <span class="font-semibold text-ink-900"><?= e(t('الصق من Excel')) ?></span>
                <span class="text-xs text-ink-500"><?= e(t('حدد الخانات في الشيت وانسخها والصقها هنا')) ?></span>
              </button>
              <?php if (can('ai.use')): ?>
              <button type="button" id="bk-ai-btn" class="group flex flex-col items-center text-center gap-2 rounded-2xl border-2 border-violet-200 bg-gradient-to-br from-violet-50 to-white hover:border-violet-400 p-5 transition">
                <span class="w-11 h-11 rounded-xl bg-violet-100 text-violet-700 grid place-items-center text-xl group-hover:scale-110 transition"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg></span>
                <span class="font-semibold text-ink-900"><?= e(t('اكتبها بالذكاء الاصطناعي')) ?></span>
                <span class="text-xs text-ink-500"><?= e(t('اكتب الفكرة وخد 10 أو 30 منشور مختلفين')) ?></span>
              </button>
              <?php endif; ?>
              <button type="button" id="bk-lib-start" class="group flex flex-col items-center text-center gap-2 rounded-2xl border-2 border-sky-200 bg-gradient-to-br from-sky-50 to-white hover:border-sky-400 p-5 transition">
                <span class="w-11 h-11 rounded-xl bg-sky-100 text-sky-700 grid place-items-center text-xl group-hover:scale-110 transition"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5M15 9.5h.01"/></svg></span>
                <span class="font-semibold text-ink-900"><?= e(t('من مكتبة الوسائط')) ?></span>
                <span class="text-xs text-ink-500"><?= e(t('اختار 50 صورة وخد 50 منشور، كل صورة في منشور')) ?></span>
              </button>
              <?php if (can('posts.create')): ?>
              <button type="button" id="bk-qc-btn" class="group flex flex-col items-center text-center gap-2 rounded-2xl border-2 border-rose-200 bg-gradient-to-br from-rose-50 to-white hover:border-rose-400 p-5 transition">
                <span class="w-11 h-11 rounded-xl bg-rose-100 text-rose-700 grid place-items-center text-xl group-hover:scale-110 transition"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v16H4zM8 9h8M8 13h8M10 17h4"/></svg></span>
                <span class="font-semibold text-ink-900"><?= e(t('بطاقات نصية')) ?></span>
                <span class="text-xs text-ink-500"><?= e(t('ارفع ملف نصوص، وتتحول كل فقرة إلى صورة بخطك ثم تُجدول')) ?></span>
              </button>
              <?php endif; ?>
              <button type="button" id="bk-new" class="group flex flex-col items-center text-center gap-2 rounded-2xl border-2 border-ink-200 hover:border-brand-400 hover:bg-brand-50/40 p-5 transition">
                <span class="w-11 h-11 rounded-xl bg-amber-50 text-amber-700 grid place-items-center text-xl group-hover:scale-110 transition"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4"/></svg></span>
                <span class="font-semibold text-ink-900"><?= e(t('اكتب هنا')) ?></span>
                <span class="text-xs text-ink-500"><?= e(t('جدول فاضي تكتب فيه على طول')) ?></span>
              </button>
            </div>
            <p id="bk-ferr" class="hidden mt-3 rounded-xl border border-red-200 bg-red-50 text-red-700 text-sm p-3" role="alert"></p>
            <div id="bk-paste" class="hidden mt-4">
              <textarea id="bk-paste-txt" rows="6" aria-label="<?= e(t('الصق من Excel')) ?>" class="input font-mono text-xs" dir="auto" placeholder="<?= e(t('الصق هنا (Ctrl+V). السطر الأول أسماء الأعمدة، مثل: النص، الحسابات، الموعد')) ?>"></textarea>
              <div class="flex gap-2 mt-2"><button type="button" id="bk-paste-go" class="btn-primary"><?= e(t('اعرض في الجدول')) ?></button><button type="button" id="bk-paste-x" class="btn-ghost"><?= e(t('إلغاء')) ?></button></div>
            </div>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 mt-4 text-sm">
              <a class="link adx-sum" download="bulk-template.csv" href="<?= e(url('bulk', ['sample' => 1])) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v12M7 11l5 5 5-5M4 20h16"/></svg> <?= e(t('نزّل الملف الجاهز')) ?></a>
              <span class="text-xs text-ink-500"><?= e(t('يمكن كتابة أسماء الأعمدة بالعربية: النص، الحسابات، الموعد، الصورة.')) ?></span>
            </div>
          </section>

          <!-- 2) المراجعة -->
          <section id="bk-grid-wrap" class="card p-4 space-y-3" style="display:none">
            <div class="flex flex-wrap items-center gap-2">
              <div class="min-w-0">
                <div class="font-semibold text-ink-900 truncate" id="bk-fname"></div>
                <div id="bk-sum" class="text-sm mt-0.5"></div>
              </div>
              <div class="ms-auto flex flex-wrap items-center gap-1.5">
                <button type="button" id="bk-undo" class="btn-ghost !py-1 text-xs" disabled title="Ctrl+Z">↶ <?= e(t('تراجع')) ?></button>
                <button type="button" id="bk-add" class="btn-ghost !py-1 text-xs">+ <?= e(t('سطر')) ?></button>
                <button type="button" id="bk-lib-add" class="btn-ghost !py-1 text-xs text-sky-700"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5M15 9.5h.01"/></svg> <?= e(t('صور من المكتبة')) ?></button>
                <?php if (can('ai.use')): ?><button type="button" id="bk-ai-add" class="btn-ghost !py-1 text-xs text-violet-700"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg> <?= e(t('زوّد بالذكاء الاصطناعي')) ?></button>
                <button type="button" id="bk-cap-btn" class="btn-ghost !py-1 text-xs text-violet-700"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg> <?= e(t('اكتب النصوص الفاضية')) ?></button><?php endif; ?>
                <button type="button" id="bk-dl" class="btn-ghost !py-1 text-xs"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v12M7 11l5 5 5-5M4 20h16"/></svg> CSV</button>
                <button type="button" id="bk-reset" class="btn-ghost !py-1 text-xs"><?= e(t('ابدأ من جديد')) ?></button>
              </div>
            </div>
            <div id="bk-notes" class="space-y-1.5"></div>
            <div id="bk-map" class="hidden rounded-xl border border-amber-200 bg-amber-50/60 p-3"></div>

            <details id="bk-tools" class="rounded-xl border border-ink-200 bg-ink-50/50" open>
              <summary class="cursor-pointer px-3 py-2 text-sm font-semibold text-ink-800"><?= ui_icon('zap', 'w-4 h-4 inline-block align-[-3px]') ?> <?= e(t('أدوات سريعة')) ?></summary>
              <div class="px-3 pb-1 flex flex-wrap items-center gap-1.5 text-xs" role="radiogroup" aria-label="<?= e(t('طبّق على')) ?>">
                <span class="text-ink-600"><?= e(t('طبّق على:')) ?></span>
                <label class="cursor-pointer"><input type="radio" name="bk-scope" value="all" checked class="peer sr-only"><span class="inline-block px-2 py-1 rounded-lg border border-ink-200 bg-white peer-checked:bg-ink-900 peer-checked:text-white peer-checked:border-ink-900"><?= e(t('كل السطور')) ?></span></label>
                <label class="cursor-pointer"><input type="radio" name="bk-scope" value="sel" class="peer sr-only"><span class="inline-block px-2 py-1 rounded-lg border border-ink-200 bg-white peer-checked:bg-ink-900 peer-checked:text-white peer-checked:border-ink-900"><?= e(t('المتحدد بس')) ?> <b id="bk-selc">0</b></span></label>
                <label class="cursor-pointer"><input type="radio" name="bk-scope" value="empty" class="peer sr-only"><span class="inline-block px-2 py-1 rounded-lg border border-ink-200 bg-white peer-checked:bg-ink-900 peer-checked:text-white peer-checked:border-ink-900"><?= e(t('الخانات الفاضية بس')) ?></span></label>
              </div>
              <div class="grid md:grid-cols-2 gap-3 p-3 pt-2">
                <?php if ($allAcc): ?>
                <div class="rounded-xl bg-white border border-ink-200 p-3 md:col-span-2 md:order-first">
                  <div class="flex flex-wrap items-center gap-2 mb-2">
                    <div class="text-xs font-semibold text-ink-700"><?= e(t('الحسابات')) ?></div>
                    <span class="text-[11px] text-ink-500"><?= e(t('اختار حسابات معينة، أو كلها. كل سطر بيتعمل منشور على الحسابات دي بالظبط.')) ?></span>
                    <button type="button" id="bk-acc-all" class="ms-auto link text-xs"><?= e(t('كل الحسابات')) ?></button>
                  </div>
                  <div class="flex flex-wrap gap-1.5" id="bk-acc-pick">
                    <?php foreach ($allAcc as $ac): ?>
                      <label class="cursor-pointer"><input type="checkbox" value="<?= e($ac['id']) ?>" data-pf="<?= e($ac['pf']) ?>" class="peer sr-only"><span class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg border border-ink-200 text-xs text-ink-700 peer-checked:border-brand-600 peer-checked:bg-brand-50 peer-checked:text-brand-800 peer-focus-visible:ring-2 ring-brand-300"><?= $plIcon($ac['pf']) ?><span><?= e($ac['name'] ?: $ac['user']) ?></span><?php if ($ac['user'] && $ac['user'] !== $ac['name']): ?><span class="text-ink-400" dir="ltr">@<?= e($ac['user']) ?></span><?php endif; ?></span></label>
                    <?php endforeach; ?>
                  </div>
                  <div class="flex flex-wrap items-center gap-2 mt-2">
                    <button type="button" id="bk-acc-apply" class="btn-primary !py-1 text-xs"><?= e(t('طبّق')) ?></button>
                  </div>
                </div>
                <?php endif; ?>
                <div class="rounded-xl bg-white border border-ink-200 p-3 space-y-2">
                  <div class="flex items-center gap-2">
                    <div class="text-xs font-semibold text-ink-700"><?= e(t('وزّع المواعيد')) ?></div>
                    <div class="ms-auto inline-flex rounded-lg border border-ink-200 p-0.5 text-[11px]" role="group">
                      <button type="button" class="bk-spm px-2 py-0.5 rounded-md bg-ink-900 text-white" aria-pressed="true" data-m="gap"><?= e(t('مسافة ثابتة')) ?></button>
                      <button type="button" class="bk-spm px-2 py-0.5 rounded-md text-ink-600 <?= $best ? '' : 'opacity-50' ?>" aria-pressed="false" data-m="best" <?= $best ? '' : 'disabled title="' . e(t('محتاج منشورات قديمة عشان نعرف أحسن أوقاتك')) . '"' ?>>★ <?= e(t('أحسن أوقاتك')) ?></button>
                      <button type="button" class="bk-spm px-2 py-0.5 rounded-md text-ink-600 <?= $bqueues ? '' : 'opacity-50' ?>" aria-pressed="false" data-m="queue" <?= $bqueues ? '' : 'disabled title="' . e(t('اعمل طابور الأول من مواعيد الطابور')) . '"' ?>><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 8h11v12H8zM5 16V4h11"/></svg> <?= e(t('من الطابور')) ?></button>
                    </div>
                  </div>
                  <div class="flex flex-wrap items-center gap-1.5 text-xs">
                    <span><?= e(t('موعد البداية')) ?></span><input type="datetime-local" data-dp-now id="bk-sp-start" aria-label="<?= e(t('موعد البداية')) ?>" class="input !h-8 !py-0 text-xs !w-auto">

                  </div>
                  <div class="bk-gap flex flex-wrap items-center gap-1.5 text-xs">
                    <div class="inline-flex rounded-lg border border-ink-200 p-0.5 text-[11px]" role="group">
                      <button type="button" class="bk-rnd px-2 py-0.5 rounded-md bg-ink-900 text-white" aria-pressed="true" data-r="0"><?= e(t('كل')) ?></button>
                      <button type="button" class="bk-rnd px-2 py-0.5 rounded-md text-ink-600" aria-pressed="false" data-r="1"><?= ui_icon('refresh', 'w-3.5 h-3.5 inline-block align-[-2px]') ?> <?= e(t('عشوائي بين')) ?></button>
                    </div>
                    <input type="number" id="bk-sp-n" aria-label="<?= e(t('المدة بين منشورين')) ?>" min="1" max="720" value="1" class="input !h-8 !py-0 text-xs !w-16">
                    <span class="bk-rnd-on hidden">-</span><input type="number" id="bk-sp-n2" aria-label="<?= e(t('أطول مدة بين منشورين')) ?>" min="1" max="720" value="3" class="bk-rnd-on hidden input !h-8 !py-0 text-xs !w-16">
                    <select id="bk-sp-u" aria-label="<?= e(t('وحدة المدة')) ?>" class="input !h-8 !py-0 text-xs !w-auto"><option value="m"><?= e(t('دقيقة')) ?></option><option value="h"><?= e(t('ساعة')) ?></option><option value="d" selected><?= e(t('يوم/أيام')) ?></option><option value="w"><?= e(t('أسبوع')) ?></option></select>
                    <span class="text-ink-500"><?= e(t('بين كل منشور والذي يليه')) ?></span>
                  </div>
                  <div class="bk-gap text-[11px] text-ink-500 rounded-lg bg-ink-50 px-2 py-1.5" id="bk-sp-pv"></div>
                  <div class="bk-gap flex flex-wrap items-center gap-1.5 text-xs">
                    <span><?= e(t('ساعات النشر')) ?></span>
                    <select id="bk-sp-from" aria-label="<?= e(t('بداية ساعات النشر')) ?>" class="input !h-8 !py-0 text-xs !w-auto"><?php for ($h = 0; $h < 24; $h++): ?><option value="<?= $h ?>" <?= $h === 9 ? 'selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option><?php endfor; ?></select>
                    <span>-</span>
                    <select id="bk-sp-to" aria-label="<?= e(t('نهاية ساعات النشر')) ?>" class="input !h-8 !py-0 text-xs !w-auto"><?php for ($h = 1; $h <= 24; $h++): ?><option value="<?= $h ?>" <?= $h === 23 ? 'selected' : '' ?>><?= sprintf('%02d:00', $h % 24) ?></option><?php endfor; ?></select>
                  </div>
                  <div class="bk-best hidden text-[11px] text-violet-700" id="bk-best-txt"></div>
                  <div class="bk-q hidden space-y-1.5">
                    <select id="bk-q-sel" aria-label="<?= e(t('الطابور')) ?>" class="input !h-8 !py-0 text-xs">
                      <?php foreach ($bqueues as $q): ?><option value="<?= e($q['id']) ?>" <?= $q['active'] ? '' : 'disabled' ?>><?= e($q['name']) ?> · <?= e(t('%s ميعاد في الأسبوع', $q['n'])) ?><?= $q['active'] ? '' : ' (' . e(t('متوقف')) . ')' ?></option><?php endforeach; ?>
                    </select>
                    <div class="text-[11px] text-ink-500"><?= e(t('بنحط مواعيد الطابور الجاية في السطور كمواعيد عادية، وتقدر تعدّل أي واحد منهم.')) ?> <a class="link" href="<?= e(url('queue')) ?>" data-modal="<?= e(url('queue')) ?>"><?= e(t('مواعيد الطابور')) ?></a></div>
                  </div>
                  <div class="flex flex-wrap gap-1" id="bk-sp-days" role="group" aria-label="<?= e(t('أيام النشر')) ?>">
                    <?php foreach ([6, 0, 1, 2, 3, 4, 5] as $dw): ?><label class="cursor-pointer"><input type="checkbox" value="<?= $dw ?>" checked class="peer sr-only"><span class="inline-block px-2 text-center py-1 rounded-md border border-ink-200 text-[11px] text-ink-500 peer-checked:bg-brand-600 peer-checked:text-white peer-checked:border-brand-600"><?= e(is_rtl() ? preg_replace('/^ال/u', '', weekday_name($dw)) : mb_substr(weekday_name($dw), 0, 3)) ?></span></label><?php endforeach; ?>
                  </div>
                  <button type="button" id="bk-sp-apply" class="btn-primary !py-1 text-xs"><?= e(t('طبّق')) ?></button>
                </div>
                <div class="rounded-xl bg-white border border-ink-200 p-3 space-y-2" id="bk-vary-box">
                  <div class="flex flex-wrap items-center gap-2"><div class="text-xs font-semibold text-ink-700"><?= e(t('غيّر صياغة المنشورات')) ?></div>
                    <span class="text-[11px] text-ink-500"><?= e(t('حتى لا ترفض المنصة المنشورات المتكررة')) ?></span></div>
                  <div class="flex flex-wrap items-center gap-1.5 text-xs">
                    <span><?= e(t('الرموز')) ?></span><input id="bk-v-set" aria-label="<?= e(t('الرموز')) ?>" class="input !h-8 !py-0 text-xs !w-40 font-mono" dir="ltr" value=".,-/*^()#!~_=+:;">
                    <span><?= e(t('الطول')) ?></span><input type="number" id="bk-v-min" aria-label="<?= e(t('أقل طول')) ?>" min="1" max="20" value="4" class="input !h-8 !py-0 text-xs !w-14"><span>-</span><input type="number" id="bk-v-max" aria-label="<?= e(t('أكبر طول')) ?>" min="1" max="30" value="9" class="input !h-8 !py-0 text-xs !w-14">
                  </div>
                  <div class="flex flex-wrap items-center gap-1.5 text-xs">
                    <span><?= e(t('المكان')) ?></span>
                    <select id="bk-v-pos" aria-label="<?= e(t('المكان')) ?>" class="input !h-8 !py-0 text-xs !w-auto"><option value="end"><?= e(t('آخر المنشور (سطر لوحده)')) ?></option><option value="tail"><?= e(t('آخر المنشور (نفس السطر)')) ?></option><option value="start"><?= e(t('أول المنشور')) ?></option></select>
                  </div>
                  <div class="rounded-lg bg-ink-50 px-2 py-1.5 text-[11px] text-ink-700 whitespace-pre-line" id="bk-v-pv" dir="auto"></div>
                  <div class="flex flex-wrap items-center gap-2">
                    <button type="button" id="bk-v-apply" class="btn-primary !py-1 text-xs"><?= e(t('طبّق')) ?></button>
                    <button type="button" id="bk-v-shuf" class="btn-ghost !py-1 text-xs"><?= ui_icon('refresh', 'w-3.5 h-3.5 inline-block align-[-2px]') ?> <?= e(t('مثال آخر')) ?></button>
                    <button type="button" id="bk-v-undo" class="btn-ghost !py-1 text-xs"><?= e(t('أزل التنويع')) ?></button>
                  </div>
                </div>
              </div>
            </details>

            <div id="bk-days" class="hidden"></div>

            <div class="flex flex-wrap items-center gap-2">
              <div id="bk-filter" class="flex flex-wrap gap-1.5" role="group">
                <button type="button" class="chip on text-xs" aria-pressed="true" data-f=""><?= e(t('الكل')) ?></button>
                <button type="button" class="chip text-xs" aria-pressed="false" data-f="bad"><?= e(t('فيها مشكلة')) ?></button>
                <button type="button" class="chip text-xs hidden" aria-pressed="false" data-f="srv"><?= e(t('مرفوضة في الفحص')) ?></button>
              </div>
              <input id="bk-q" type="search" aria-label="<?= e(t('ابحث في النصوص')) ?>" class="input !h-8 text-xs w-full sm:w-48 ms-auto" placeholder="<?= e(t('دوّر في النصوص…')) ?>">
            </div>
            <div id="bk-selbar" class="hidden sticky top-16 z-10 rounded-xl bg-ink-900 text-white px-3 py-2 text-xs flex flex-wrap items-center gap-2">
              <b id="bk-seln"></b>
              <button type="button" id="bk-sel-dup" class="rounded-md bg-white/10 hover:bg-white/20 px-2 py-1"><?= e(t('كرّرهم')) ?></button>
              <button type="button" id="bk-sel-del" class="rounded-md bg-red-500/80 hover:bg-red-500 px-2 py-1"><?= e(t('امسحهم')) ?></button>
              <button type="button" id="bk-sel-x" class="ms-auto rounded-md hover:bg-white/10 px-2 py-1"><?= e(t('إلغاء التحديد')) ?></button>
            </div>
            <div class="overflow-auto max-h-[30rem] rounded-xl border border-ink-200" dir="ltr"><table class="w-full text-xs" id="bk-grid"></table></div>
            <p class="text-[11px] text-ink-500"><?= e(t('دوس على أي خانة عشان تعدّلها. التعديلات بتتبعت مع الملف.')) ?></p>
          </section>

          <!-- 3) الرفع -->
          <section id="bk-send" class="card p-5 space-y-3" style="display:none">
            <div class="grid sm:grid-cols-2 gap-2">
              <label class="cursor-pointer"><input type="radio" name="mode" value="check" checked class="peer sr-only">
                <span class="block h-full rounded-xl border-2 border-ink-200 p-3 peer-checked:border-brand-600 peer-checked:bg-brand-50/50 peer-focus-visible:ring-2 ring-brand-300">
                  <span class="font-semibold text-ink-900"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M11 18a7 7 0 100-14 7 7 0 000 14zM20 20l-4-4"/></svg> <?= e(t('افحص بس')) ?></span>
                  <span class="block text-xs text-ink-500 mt-0.5"><?= e(t('لا يُنشأ أي منشور. تعرف فقط أي الأسطر سليم وأيها يحتاج تصحيحًا.')) ?></span></span></label>
              <label class="cursor-pointer"><input type="radio" name="mode" value="create" class="peer sr-only">
                <span class="block h-full rounded-xl border-2 border-ink-200 p-3 peer-checked:border-brand-600 peer-checked:bg-brand-50/50 peer-focus-visible:ring-2 ring-brand-300">
                  <span class="font-semibold text-ink-900"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 17l6-6 4 4 8-8M15 7h6v6"/></svg> <?= e(t('اعمل المنشورات')) ?></span>
                  <span class="block text-xs text-ink-500 mt-0.5"><?= e($needAp ? t('يُرسل كل سطر سليم إلى المدير للموافقة، ثم يُزال من الجدول.') : t('يُجدول كل سطر سليم أو يُنشر، ثم يُزال من الجدول حتى لا يتكرر.')) ?></span></span></label>
            </div>
            <label id="bk-tt" class="hidden flex items-start gap-2 rounded-xl border border-ink-200 p-3 text-sm cursor-pointer"><input type="checkbox" id="bk-tt-ok" class="mt-1"><span><?= e(t('راجعت محتوى أسطر تيك توك، وأوافق على نشره للجميع مع السماح بالتعليقات والديو والاستيتش، وأؤكد حقي في استخدام الموسيقى والصور.')) ?></span></label>
            <?php $bkD = array_filter(['youtube' => t('يوتيوب: يُنشر الفيديو عامًّا للكل، وغير مخصص للأطفال.'), 'tiktok' => t('تيك توك: يُنشر للكل، مع السماح بالتعليقات والديو والاستيتش.'), 'pinterest' => t('بنترست: يُحفظ في أول لوحة في الحساب.')], function ($k) use ($allPl) { return in_array($k, $allPl, true); }, ARRAY_FILTER_USE_KEY);
            if ($bkD): ?><div class="rounded-xl bg-ink-50 p-3 text-xs text-ink-700" id="bk-defs"><b><?= e(t('إعدادات ثابتة في الرفع بالجملة:')) ?></b><ul class="mt-1 space-y-0.5"><?php foreach ($bkD as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul><p class="mt-1 text-ink-500"><?= e(t('لإعدادات مختلفة أنشئ المنشور من «منشور جديد».')) ?></p></div><?php endif; ?>
            <div class="flex flex-wrap items-center gap-3">
              <button class="btn-primary" id="bk-go"><?= e(t('ابدأ')) ?></button>
              <span id="bk-go-hint" class="text-xs text-ink-500"></span>
            </div>
            <div id="bk-prog" class="hidden">
              <div class="flex justify-between text-xs text-ink-600 mb-1"><span id="bk-prog-t"></span><span id="bk-prog-say" class="sr-only" role="status"></span><span id="bk-prog-p"></span></div>
              <div id="bk-prog-pb" class="h-2 rounded-full bg-ink-100 overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="<?= e(t('تقدّم الرفع')) ?>"><div id="bk-prog-bar" class="h-full bg-gradient-to-l from-brand-600 to-cyan-500 transition-all" style="width:0"></div></div>
              <div class="flex items-center gap-2 mt-2 flex-wrap">
                <button type="button" id="bk-pause" class="btn-ghost !py-1 text-xs"><?= e(t('إيقاف مؤقت')) ?></button>
                <button type="button" id="bk-stop" class="btn-ghost !py-1 text-xs !text-red-600"><?= e(t('إيقاف نهائي')) ?></button>
                <span class="ms-auto text-xs text-ink-500"><b class="text-lime-600" id="bk-fok">0</b> <?= e(t('مقبول')) ?> · <b class="text-red-600" id="bk-fbad">0</b> <?= e(t('مرفوض')) ?></span>
              </div>
              <ul id="bk-feed" class="mt-2 max-h-56 overflow-auto rounded-xl border border-ink-100 bg-ink-50/40 p-2 text-xs space-y-1 hidden" aria-label="<?= e(t('نتيجة كل سطر')) ?>"></ul>
            </div>
          </section>
        </form>

        <div id="bk-ai" class="fixed inset-0 z-[60] hidden grid place-items-center p-4" aria-hidden="true">
          <div class="absolute inset-0 bg-ink-900/40" data-close></div>
          <div class="relative card p-5 w-full max-w-lg space-y-3" role="dialog" aria-modal="true" aria-labelledby="bk-ai-h">
            <h3 id="bk-ai-h" class="font-bold text-ink-900"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg> <?= e(t('اكتب المنشورات بالذكاء الاصطناعي')) ?></h3>
            <textarea id="bk-ai-topic" aria-label="<?= e(t('الفكرة')) ?>" data-ai="from_idea,improve" class="input" rows="4" maxlength="1500" placeholder="<?= e(t('الفكرة، مثل: عروض رمضان على المشويات، توصيل مجاني داخل %s', cx('city'))) ?>"></textarea>
            <div>
              <span class="label"><?= e(t('العدد')) ?></span>
              <div class="flex flex-wrap gap-1.5" id="bk-ai-n"><?php foreach ([5, 10, 20, 30] as $i => $n): ?><label class="cursor-pointer"><input type="radio" name="bk-ai-n" value="<?= $n ?>" class="peer sr-only" <?= $n === 10 ? 'checked' : '' ?>><span class="inline-block px-3 py-1 rounded-lg border border-ink-200 text-sm peer-checked:bg-violet-600 peer-checked:text-white peer-checked:border-violet-600"><?= $n ?></span></label><?php endforeach; ?></div>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <label class="block"><span class="label"><?= e(t('الأسلوب')) ?></span><select id="bk-ai-tone" class="input"><option value="normal"><?= e(t('ودود')) ?></option><option value="sales"><?= e(t('بيعي')) ?></option><option value="fun"><?= e(t('مرح')) ?></option><option value="formal"><?= e(t('رسمي')) ?></option></select></label>
              <label class="block"><span class="label"><?= e(t('اللغة')) ?></span><select id="bk-ai-lang" class="input"><?php foreach (['eg' => t('مصري'), 'gulf' => t('خليجي'), 'msa' => t('فصحى'), 'en' => 'English'] as $lk => $ll): ?><option value="<?= $lk ?>"<?= $lk === $bkLang ? ' selected' : '' ?>><?= e($ll) ?></option><?php endforeach; ?></select></label>
            </div>
            <div class="flex flex-wrap gap-4 text-sm">
              <label class="flex items-center gap-1.5"><input type="checkbox" id="bk-ai-emoji" checked> <?= e(t('إيموجي')) ?></label>
              <label class="flex items-center gap-1.5"><input type="checkbox" id="bk-ai-tags" checked> <?= e(t('هاشتاجات')) ?></label>
            </div>
            <p class="text-xs text-ink-500"><?= e(t('المنشورات بتنزل في الجدول وتراجعها وتعدّلها قبل أي رفع. بيستهلك من رصيد الذكاء الاصطناعي.')) ?></p>
            <div class="flex items-center gap-2"><button type="button" id="bk-ai-go" class="btn-primary flex-1"><?= e(t('اكتب')) ?></button><button type="button" class="btn-ghost" data-close><?= e(t('إلغاء')) ?></button></div>
            <div id="bk-ai-msg" class="text-xs" role="status"></div>
          </div>
        </div>

        <div id="bk-lib" class="fixed inset-0 z-[60] hidden" aria-hidden="true">
          <div class="absolute inset-0 bg-ink-900/40" data-close></div>
          <div class="absolute inset-2 sm:inset-6 lg:inset-x-16 lg:inset-y-8 card flex flex-col overflow-hidden" role="dialog" aria-modal="true" aria-labelledby="bk-lib-h">
            <div class="flex flex-wrap items-center gap-2 p-3 border-b border-ink-100">
              <h3 id="bk-lib-h" class="font-bold text-ink-900"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5M15 9.5h.01"/></svg> <?= e(t('مكتبة الوسائط')) ?></h3>
              <div class="inline-flex rounded-lg border border-ink-200 p-0.5 text-xs" role="group" id="bk-lib-kind">
                <button type="button" data-k="image" class="px-2.5 py-1 rounded-md bg-ink-900 text-white"><?= e(t('صور')) ?></button>
                <button type="button" data-k="video" class="px-2.5 py-1 rounded-md text-ink-600"><?= e(t('فيديو')) ?></button>
              </div>
              <select id="bk-lib-folder" class="input !h-8 !py-0 text-xs !w-auto"><option value=""><?= e(t('كل الفولدرات')) ?></option></select>
              <input id="bk-lib-q" type="search" aria-label="<?= e(t('ابحث في المكتبة')) ?>" class="input !h-8 text-xs w-40" placeholder="<?= e(t('دوّر…')) ?>">
              <button type="button" id="bk-lib-all" class="btn-ghost !py-1 text-xs"><?= e(t('اختار الكل')) ?></button>
              <?php if (can('posts.create')): ?>
              <label class="btn-ghost !py-1 text-xs cursor-pointer"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20V8M7 13l5-5 5 5M4 4h16"/></svg> <?= e(t('ارفع من جهازك')) ?><input type="file" id="bk-lib-up" multiple accept="image/*,video/*" class="sr-only"></label>
              <?php endif; ?>
              <button type="button" class="btn-ghost !py-1 text-xs ms-auto" data-close aria-label="<?= e(t('اقفل')) ?>">✕</button>
            </div>
            <div id="bk-lib-drop" class="flex-1 overflow-y-auto p-3 relative">
              <div id="bk-lib-grid" class="grid grid-cols-3 sm:grid-cols-5 lg:grid-cols-7 xl:grid-cols-8 gap-2"></div>
              <div id="bk-lib-more" class="hidden text-center py-3"><button type="button" class="btn-ghost text-xs"><?= e(t('اعرض أكتر')) ?></button></div>
              <div id="bk-lib-empty" class="hidden text-center text-sm text-ink-500 py-12"><?= e(t('مفيش ملفات هنا. اسحب صور من جهازك على المربع ده عشان ترفعها.')) ?></div>
              <div id="bk-lib-dz" class="hidden absolute inset-2 rounded-2xl border-2 border-dashed border-sky-500 bg-sky-50/90 grid place-items-center text-sky-800 font-semibold"><?= e(t('سيب الصور هنا عشان ترفعها للمكتبة')) ?></div>
            </div>
            <div class="border-t border-ink-100 p-3 flex flex-wrap items-center gap-2">
              <span class="text-sm"><b id="bk-lib-n">0</b> <?= e(t('متحدد')) ?></span>
              <span id="bk-lib-msg" class="text-xs text-ink-500"></span>
              <div class="ms-auto flex flex-wrap items-center gap-2" id="bk-lib-acts">
                <button type="button" data-a="row" class="btn-primary text-sm hidden"><?= e(t('حطها في السطر ده')) ?></button>
                <button type="button" data-a="new" class="btn-primary text-sm"><?= e(t('منشور لكل صورة')) ?></button>
                <button type="button" data-a="spread" class="btn-ghost text-sm"><?= e(t('صورة لكل سطر موجود')) ?></button>
                <button type="button" data-a="same" class="btn-ghost text-sm"><?= e(t('نفس الصور لكل السطور')) ?></button>
              </div>
            </div>
          </div>
        </div>

        <div id="bk-cap" class="fixed inset-0 z-[60] hidden grid place-items-center p-4" aria-hidden="true">
          <div class="absolute inset-0 bg-ink-900/40" data-close></div>
          <div class="relative card p-5 w-full max-w-lg space-y-3" role="dialog" aria-modal="true" aria-labelledby="bk-cap-h">
            <h3 id="bk-cap-h" class="font-bold text-ink-900"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></svg> <?= e(t('اكتب نص لكل سطر فاضي')) ?></h3>
            <p class="text-sm text-ink-600" id="bk-cap-info"></p>
            <textarea id="bk-cap-brief" aria-label="<?= e(t('معلومات عن الحملة')) ?>" data-ai="improve,shorten" class="input" rows="3" maxlength="800" placeholder="<?= e(t('معلومة عن الحملة (اختياري): مثلاً "خصم 20% لحد آخر الشهر، التوصيل مجاني"')) ?>"></textarea>
            <label id="bk-cap-vis-l" class="flex items-start gap-2 rounded-xl border border-violet-200 bg-violet-50/60 p-3 cursor-pointer">
              <input type="checkbox" id="bk-cap-vis" class="mt-1" checked>
              <span><span class="font-semibold text-ink-900 text-sm"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 15a3 3 0 100-6 3 3 0 000 6z"/></svg> <?= e(t('خلّي الذكاء الاصطناعي يشوف الصور')) ?></span>
                <span class="block text-xs text-ink-600 mt-0.5" id="bk-cap-vis-t"></span></span>
            </label>
            <label class="block"><span class="label"><?= e(t('اللغة')) ?></span><select id="bk-cap-lang" class="input"><?php foreach (['eg' => t('مصري'), 'gulf' => t('خليجي'), 'msa' => t('فصحى'), 'en' => 'English'] as $lk => $ll): ?><option value="<?= $lk ?>"<?= $lk === $bkLang ? ' selected' : '' ?>><?= e($ll) ?></option><?php endforeach; ?></select></label>
            <div id="bk-cap-prog" class="hidden"><div class="h-2 rounded-full bg-ink-100 overflow-hidden"><div id="bk-cap-bar" class="h-full bg-violet-500 transition-all" style="width:0"></div></div></div>
            <div class="flex items-center gap-2"><button type="button" id="bk-cap-go" class="btn-primary flex-1"><?= e(t('اكتب')) ?></button><button type="button" class="btn-ghost" data-close><?= e(t('إلغاء')) ?></button></div>
            <div id="bk-cap-msg" class="text-xs" role="status"></div>
          </div>
        </div>

        <div id="bk-pv" class="fixed inset-0 z-[60] hidden grid place-items-center p-4" aria-hidden="true">
          <div class="absolute inset-0 bg-ink-900/40" data-close></div>
          <div class="relative card w-full max-w-md overflow-hidden" role="dialog" aria-modal="true" aria-label="<?= e(t('معاينة')) ?>">
            <div id="bk-pv-body"></div>
            <div class="p-3 border-t border-ink-100 flex items-center gap-2"><button type="button" id="bk-pv-prev" aria-label="<?= e(t('السابق')) ?>" class="btn-ghost !py-1 text-xs"><?= is_rtl() ? '→' : '←' ?></button><span id="bk-pv-n" class="text-xs text-ink-500"></span><button type="button" id="bk-pv-next" aria-label="<?= e(t('التالي')) ?>" class="btn-ghost !py-1 text-xs"><?= is_rtl() ? '←' : '→' ?></button><button type="button" class="btn-ghost !py-1 text-xs ms-auto" data-close><?= e(t('اقفل')) ?></button></div>
          </div>
        </div>

        <div id="bk-res" aria-live="polite"></div>

      </div>

      <aside class="space-y-4 h-fit lg:sticky lg:top-20">
        <details class="card p-4" open>
          <summary class="adx-sum text-ink-900 text-sm"><?= e(t('دليل الأعمدة')) ?></summary>
          <ul class="space-y-2 text-sm mt-3">
            <?php foreach ($cols as [$c, $desc, $req]): ?>
              <li><code class="badge" dir="ltr"><?= e($c) ?></code> <?php if ($req): ?><span class="text-xs text-red-600"><?= e(t('مطلوب')) ?></span><?php endif; ?>
                <span class="block text-ink-600 text-xs mt-0.5"><?= e($desc) ?></span></li>
            <?php endforeach; ?>
          </ul>
          <p class="text-xs text-ink-500 mt-2"><?= e(t('لكل سطر طريقة واحدة: schedule_time أو use_queue أو publish_now أو is_draft. الحد الأقصى 5000 سطر.')) ?></p>
        </details>
      </aside>
    </div>
    <script<?= csp_nz() ?>>window.BKX = <?= json_encode([
        'tz' => site_timezone(), 'url' => url('bulk'), 'csrf' => csrf_token(), 'cal' => url('calendar'), 'edit' => url('post_edit'),
        'platforms' => array_keys(platform_icons()), 'connected' => $allPl, 'accounts' => array_values($allAcc ?? []), 'qslots' => url('bulk', ['ajax' => 'qslots']), 'icons' => array_map(function ($i) { return $i; }, $icons),
        'rtl' => is_rtl(), 'lang' => lang(), 'media' => ['list' => url('media', ['ajax' => 'list']), 'post' => url('media'), 'thumb' => url('media', ['file' => '__ID__', 'thumb' => 1]), 'file' => url('media', ['file' => '__ID__']), 'canUp' => can('posts.create')], 'best' => $best, 'black' => json_decode((string)setting('ps_blackout_' . (int)ws('id'), '[]'), true) ?: [], 'ws' => (int)ws('id'), 'brand' => (string)ws('name'),
        'plNames' => array_combine(array_keys(platform_icons()), array_map('platform_label', array_keys(platform_icons()))),
        'cols' => ['post_content' => t('نص المنشور'), 'accounts' => t('الحسابات'), 'platforms' => t('المنصات'), 'schedule_time' => t('موعد النشر'), 'tz' => t('المنطقة الزمنية'), 'media_urls' => t('الصور والفيديو'), 'title' => t('العنوان'), 'use_queue' => t('في الطابور'), 'publish_now' => t('نشر الآن'), 'is_draft' => t('مسودة')],
        'lim' => ps_text_limits(), 'uid' => (int)(current_user()['id'] ?? 0), 'approval' => $needAp, 'posts' => url('posts'), 'approvals' => url('approvals'),
        's' => [
            'nomatch' => t('لا يوجد سطر يطابق البحث أو التصفية.'), 'draftDel' => t('ستُحذف المسودة المحفوظة على هذا الجهاز (%s سطر)، ولا يمكن التراجع.'),
            'rows' => t('%s سطر'), 'ok' => t('%s سليم'), 'bad' => t('%s فيه مشكلة'), 'need' => t('عمود ناقص: %s'), 'req' => t('اكتب نصًا أو أضف صورة'), 'conf' => t('اختر طريقة واحدة: نشر الآن أو مسودة أو طابور.'), 'confT' => t('السطر فيه موعد و«نشر الآن» معًا. أبقِ واحدًا منهما.'), 'amb' => t('أكثر من حساب بهذا الاسم: %s. اكتبه مثل facebook:الاسم'), 'plNone' => t('لا يوجد حساب مربوط على: %s'), 'plConv' => t('حوّلنا عمود المنصات إلى حساباتك على كل منصة. راجع الحسابات قبل الرفع.'), 'tzBad' => t('المنطقة الزمنية غير صحيحة'),
            'xlsx' => t('هذا ملف Excel. احفظه بصيغة CSV من «حفظ باسم»، أو انسخ الخلايا والصقها هنا.'), 'big' => t('الملف أكبر من 5 ميجا.'), 'noread' => t('تعذّرت قراءة الملف.'), 'norows' => t('لا توجد أسطر تحت أسماء الأعمدة.'), 'legacy' => t('قُرئ الملف بترميز عربي قديم. راجع النصوص.'), 'first600' => t('يعرض الجدول أول 600 سطر من %s. استخدم البحث للوصول إلى الباقي، وكلها تُرفع.'),
            'selOnly' => t('المحدد فقط:'), 'modeC' => t('إنشاء'), 'modeK' => t('فحص فقط'), 'okCheck' => t('سليم، ولم يُنشأ بعد'), 'skip' => t('أُنشئ من قبل، فلم يتكرر'), 'okAp' => t('أُرسل للموافقة'), 'okNew' => t('أُنشئ'), 'busy' => t('خدمة النشر مشغولة. نكمل بعد %s ث، ونبدأ بـ %s سطر مؤجل.'), 'rest' => t('استراحة قصيرة. الدفعة %s من %s بعد %s ث'), 'giveup' => t('لم نتأكد من نتيجته. راجع صفحة المنشورات قبل رفعه مرة أخرى.'), 'net' => t('انقطع الاتصال بالموقع.'), 'sess' => t('انتهت جلستك أو تغيّرت الصفحة. حدّث الصفحة، وأسطرك محفوظة.'),
            'passed' => t('%s سطر اجتاز الفحص، ولم يُنشأ بعد.'), 'mkNow' => t('أنشئها الآن'), 'eg' => t('مثال: %s'), 'ptext' => t('نص المنشور…'), 'nocol' => t('لا يوجد عمود لنص المنشور.'), 'confirmAp' => t('سيُرسل %s سطر إلى المدير للموافقة، ولن يُنشر شيء قبل قبوله.'), 'confirmOn' => t('الحسابات: %s'), 'openap' => t('افتح الموافقات'), 'ttneed' => t('أكّد إقرار تيك توك أولًا.'), 'vars' => t('متغير بلا عمود: %s'), 'date' => t('الميعاد لازم يكون بالشكل 2026-12-01 10:00'),
            'past' => t('الميعاد ده عدّى'), 'plat' => t('منصة مش معروفة: %s'), 'x' => t('أطول من 280 حرف (X)'), 'url' => t('الرابط لازم يبدأ بـ http'), 'when' => t('محتاج ميعاد أو use_queue أو publish_now أو is_draft'),
            'noacc' => t('مفيش حساب %s مربوط'), 'copied' => t('اتنسخ'), 'max' => t('أكتر من 5000 سطر'), 'pick' => t('اختار ملف أو اكتب سطر واحد على الأقل.'), 'del' => t('شيل'), 'edited' => t('(متعدّل)'),
            'mapped' => t('فهمنا الأعمدة: %s'), 'unknown' => t('أعمدة مش معروفة - اختار هي إيه أو سيبها تتجاهل:'), 'ignore' => t('تجاهل'), 'merged' => t('دمجنا عمودين التاريخ والوقت في ميعاد واحد'),
            'fixdates' => t('صلّحنا %s ميعاد لصيغة 2026-12-01 10:00'), 'fixpl' => t('صلّحنا أسماء المنصات في %s سطر'), 'notime' => t('%s ميعاد كان من غير ساعة، حطينا 10:00'),
            'dropped' => t('حُذف عمود profiles، فالحسابات هي التي تحدد مكان النشر'), 'days' => t('توزيع المنشورات على الأيام'), 'queue' => t('%s في الطابور'), 'now' => t('%s فوري'), 'draft' => t('%s مسودة'),
            'plpick' => t('اختار منصة واحدة على الأقل'), 'spstart' => t('اختار ميعاد البداية'), 'applied' => t('اتطبّق على %s سطر'),
            'goCheck' => t('هنفحص %s سطر على %s دفعة'), 'goCreate' => t('هيتعمل منشور لكل سطر سليم (%s سطر على %s دفعة)'), 'confirm' => t('هيتعمل منشور لكل سطر سليم من %s سطر، و%s منهم هيتنشر فوراً. تكمل؟'),
            'batch' => t('دفعة %s من %s'), 'done' => t('خلصنا'), 'stopped' => t('وقفنا عند الدفعة %s: %s'), 'res' => t('نتيجة الفحص'), 'resC' => t('نتيجة الرفع'),
            'retry' => t('خدمة النشر مشغولة. نعيد بعد %s ث الدفعة %s من %s'),
            'pause' => t('إيقاف مؤقت'), 'resume' => t('استئناف'), 'stop' => t('إيقاف'), 'paused' => t('متوقف مؤقتًا - دوس استئناف للمتابعة'), 'userstop' => t('وقفنا عند الدفعة %s بطلبك.'), 'okN' => t('مقبول'), 'badN' => t('مرفوض'), 'rejected' => t('اترفض'),
            'tot' => t('السطور'), 'okL' => t('سليم'), 'badL' => t('فيه مشكلة'), 'probs' => t('المشاكل وإزاي تصلحها'), 'nrows' => t('%s سطر'), 'show' => t('اعرضهم في الجدول'),
            'allok' => t('كل السطور سليمة 🎉 اختار "اعمل المنشورات" ودوس ابدأ.'), 'created' => t('اتعمل %s منشور واتشالوا من الجدول.'), 'opencal' => t('افتح التقويم'),
            'srv' => t('الفحص: %s'),
            'libn' => t('%s ملف'), 'libup' => t('بنرفع %s ملف…'), 'libdone' => t('اترفع %s ملف'), 'libpick' => t('اختار صورة واحدة على الأقل'), 'libnew' => t('اتعمل %s منشور، كل صورة في منشور.'),
            'libspread' => t('اتحطت صورة لكل سطر في %s سطر'), 'libsame' => t('اتحطت نفس الصور في %s سطر'), 'libcycle' => t('الصور أقل من السطور، فبتتكرر بالترتيب'), 'libmissing' => t('الصورة دي مش موجودة في المكتبة'),
            'visinfo' => t('%s سطر فيهم صورة. النص هيبقى عن اللي في الصورة فعلًا، بس أغلى بكتير وأبطأ (5 صور في كل طلب). الموديل لازم يكون بيقرا صور.'), 'visnone' => t('مفيش صور في السطور الفاضية، فهنكتب من الأسماء.'), 'saw' => t('شاف %s صورة'),
            'capinfo' => t('هنكتب نص لـ %s سطر نصهم فاضي، من وصف الصورة أو اسمها. بيستهلك من رصيد الذكاء الاصطناعي.'), 'capnone' => t('مفيش سطور نصها فاضي'), 'capwait' => t('بنكتب %s من %s…'), 'capdone' => t('اتكتب %s نص. راجعهم قبل الرفع.'), 'pickrow' => t('اختار صورة'),
            'accN' => t('%s حساب'), 'accPick' => t('اختار حساب واحد على الأقل'), 'accBad' => t('حساب مش موجود: %s'), 'qWait' => t('بنجيب مواعيد الطابور…'), 'qDone' => t('اتحط %s ميعاد من طابور "%s"'), 'accMode' => t('السطور فيها حسابات محددة، فكل سطر هيتعمل منشور لوحده (أبطأ شوية).'), 'accCleared' => t('رجعنا للمنصات: كل منشور هيروح على كل حسابات المنصة'),
            'lim' => t('أطول من حد %s (%s حرف)'), 'black' => t('هذا الموعد من الأوقات الممنوع فيها النشر'), 'dup' => t('النص ده متكرر'), 'dups' => t('%s نص متكرر'), 'sel' => t('%s متحدد'), 'saved' => t('عندك شغل متحفظ: %s سطر من "%s" (%s)'),
            'aiwait' => t('بنكتب…'), 'aidone' => t('اتضاف %s منشور. وزّع المواعيد عليهم من الأدوات.'), 'aitopic' => t('اكتب الفكرة الأول.'), 'nosel' => t('حدد سطور الأول من الخانة اللي على الشمال'),
            'bestt' => t('هنستخدم أحسن أوقاتك: %s'), 'nofit' => t('مفيش مواعيد كفاية في الأيام والساعات دي لـ %s سطر'), 'pv' => t('معاينة'), 'pvof' => t('%s من %s'), 'nowL' => t('فورًا'), 'queueL' => t('في الطابور'), 'draftL' => t('مسودة'), 'left' => t('فاضل %s سطر محتاجين تصليح'), 'reset' => t('هتمسح الجدول وتبدأ من الأول. متأكد؟'), 'empty' => t('مفيش سطور'),
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/wall-clock.js?v=<?= asset_v('assets/wall-clock.js') ?>"></script>
    <script src="assets/ui-bulk.js?v=<?= asset_v('assets/ui-bulk.js') ?>"></script>
    <?php if (can('posts.create')): include __DIR__ . '/../partials/quote_cards.php'; endif; ?>
    <?php
}, ['hideTitle' => true]);
