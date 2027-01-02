<?php
/** إدارة المنصة: تكاملات المنصة، بتصميم صفحة تكاملات الشركات. خدمات تعمل لكل الشركات، والحفظ في system.php */
admin_only();

/** فحص حقيقي للخدمة: يعيد نص النجاح أو يرمي السبب */
$igTest = function (string $k): string {
    switch ($k) {
        case 'openverse': stock_get($k, '', ['q' => 'office', 'page_size' => 1], ''); return t('يعمل');
        case 'pixabay': stock_get($k, '', ['per_page' => 3], stock_key($k)); return t('المفتاح يعمل');
        case 'pexels': stock_get($k, 'v1/curated', ['per_page' => 1], stock_key($k)); return t('المفتاح يعمل');
        case 'smtp': smtp_check(smtp_platform_config()); return t('الخادم يقبل تسجيل الدخول');
        case 'wa-agent': $r = wa_agent_api('GET', '/instance/connectionState/{instance}'); $st = (string)($r['instance']['state'] ?? $r['state'] ?? ''); if ($st !== 'open') throw new RuntimeException(t('رقم واتساب غير متصل بالخادم الآن. أعد ربطه من لوحة الخادم.')); return t('الرقم متصل');
        case 'fx': $png = cpl_fx_render('Test', 'shadow', '067a48', '', 40, 300, false); if ($png === null) throw new RuntimeException(t('الخدمة لم ترسم الصورة التجريبية. راجع الرابط والرمز.')); return t('الخدمة تعمل');
    }
    throw new RuntimeException(t('إجراء غير معروف.'));
};
$igOn = ['openverse' => true, 'pixabay' => stock_key('pixabay') !== '', 'pexels' => stock_key('pexels') !== '', 'smtp' => (bool)smtp_platform_config(), 'wa-agent' => wa_agent_ready(), 'fx' => (string)setting('fx_render_url', '') !== ''];

$igJson = function (array $a) { header('Content-Type: application/json; charset=utf-8'); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test') {
    $k = in_str($_POST, 'svc', 20); if (empty($igOn[$k])) $igJson(['ok' => false, 'error' => t('إجراء غير معروف.')]);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    try { $r = ['ok' => true, 'info' => $igTest($k)]; } catch (Throwable $e) { error_log('intg test ' . $k . ': ' . $e->getMessage()); $m = $e->getMessage(); if ($k === 'smtp' || preg_match('/curl|timed out|Failed to connect|Could not resolve/i', $m)) $m = t('تعذّر الاتصال بالخدمة أو رفضت البيانات. راجع القيم، والتفاصيل في سجل أخطاء الخادم.'); $r = ['ok' => false, 'error' => mb_substr($m, 0, 200)]; }
    setting_json_edit('intg_st', function ($j) use ($k, $r) { $j = (array)$j; $j[$k] = ['ok' => $r['ok'], 'm' => $r['info'] ?? $r['error'], 'at' => time()]; return $j; });
    $igJson($r + ['at' => fmt_date(gmdate('Y-m-d H:i:s'), 'd/m/Y H:i')]);
}
$intg = true;
require __DIR__ . '/system.php'; // يعالج الحفظ ثم يحوّل، أو يعود إلى هنا

require_once __DIR__ . '/../views/ai_settings.php';
render(t('تكاملات المنصة'), 'admin_integrations', function () use ($igOn) {
    $S = function (string $k, string $d = '') { return (string)setting($k, $d); }; $wc = wa_agent_cfg(); $st = json_decode($S('intg_st'), true) ?: [];
    $in = function (string $n, string $l, string $v, string $attr = '', string $hint = '') { return '<label class="block"><span class="label">' . e($l) . '</span><input name="' . $n . '" value="' . e($v) . '" class="input" ' . $attr . '>' . ($hint !== '' ? '<span class="block text-xs text-ink-500 mt-1">' . e($hint) . '</span>' : '') . '</label>'; };
    $sec = function (string $n, string $l, bool $has, bool $del = false) { return '<div><label class="block"><span class="label">' . e($l) . '</span><span class="relative block"><input name="' . $n . '" type="password" dir="ltr" autocomplete="new-password" class="input" style="padding-inline:2.75rem" placeholder="' . e($has ? t('محفوظ. اتركه فارغًا للإبقاء عليه') : t('غير محفوظ')) . '"><button type="button" data-reveal class="absolute end-2 top-1/2 -translate-y-1/2 p-1.5 text-ink-400" aria-pressed="false" aria-label="' . e(t('إظهار')) . '">' . ui_icon('eye', 'w-4 h-4') . '</button></span></label>' . ($has && $del ? '<label class="flex items-center gap-1.5 text-xs text-ink-500 mt-1"><input type="checkbox" name="' . $n . '_del" value="1"> ' . e(t('حذف القيمة المحفوظة')) . '</label>' : '') . '</div>'; };
    $btn = function (string $a, string $l, string $c = 'btn-primary w-full') { return '<button name="action" value="' . $a . '" class="' . $c . '">' . e($l) . '</button>'; };
    $copy = function (string $l, string $v, bool $show) { return '<div><span class="label">' . e($l) . '</span><div class="flex items-center gap-2">' . ($show ? '<code dir="ltr" class="flex-1 min-w-0 break-all text-xs rounded-xl bg-ink-100 px-3 py-2">' . e($v) . '</code>' : '') . '<button type="button" class="btn-ghost shrink-0" data-copy="' . e($v) . '" data-done="' . e(t('نُسخ')) . '">' . e(t('نسخ')) . '</button></div></div>'; };
    $cats = ['media' => t('الصور والفيديو'), 'comm' => t('التواصل'), 'tools' => t('التصميم')];
    $R = [
        'smtp' => ['name' => t('البريد (SMTP)'), 'logo' => '@', 'color' => '#2563EB', 'cat' => 'comm', 'description' => t('يرسل التقارير والتنبيهات وروابط استعادة كلمة المرور لكل الشركات.'), 'docs' => ''],
        'wa-agent' => ['name' => t('واتساب (Evolution)'), 'logo' => 'W', 'ic' => 'whatsapp', 'color' => '#25D366', 'cat' => 'comm', 'description' => t('الرقم الذي يراسله العملاء ليتحدثوا مع الوكيل بالنص أو بالصوت، ويعمل عبر Evolution API.'), 'docs' => 'https://doc.evolution-api.com/'],
        'openverse' => ['name' => 'Openverse', 'logo' => 'O', 'color' => '#C52B9B', 'cat' => 'media', 'description' => t('صور مجانية من الملكية العامة وCC0. تعمل دون مفتاح ولا تتطلب ذكر المصدر.'), 'docs' => ''],
        'pixabay' => ['name' => 'Pixabay', 'logo' => 'P', 'color' => '#0A9E5C', 'cat' => 'media', 'description' => t('يضيف الفيديوهات المجانية والمزيد من الصور لكل الشركات بمفتاح مجاني.'), 'docs' => 'https://pixabay.com/api/docs/'],
        'pexels' => ['name' => 'Pexels', 'logo' => 'Px', 'color' => '#05A081', 'cat' => 'media', 'description' => t('مصدر إضافي للصور والفيديوهات المجانية، إن كان لديك مفتاح.'), 'docs' => 'https://www.pexels.com/api/'],
        'fx' => ['name' => t('خدمة مؤثرات النص'), 'logo' => 'Fx', 'color' => '#7C3AED', 'cat' => 'tools', 'description' => t('خادم يرسم عناوين التصاميم بمؤثرات مثل الذهبي والنيون. اتركه فارغًا لاستخدام الرسم الأساسي.'), 'docs' => ''],
    ];
    $uses = ['smtp' => [t('روابط استعادة كلمة المرور ودعوات الفريق'), t('التقارير والتنبيهات لكل شركة لم تربط بريدها')],
        'wa-agent' => [t('وكيل ungiz.com يرد على العملاء بالنص والصوت'), t('ربط واتساب الشخصي لكل مستخدم'), t('صفحة محادثات واتساب للإدارة')],
        'openverse' => [t('صور مجانية في مكتبة الوسائط والمصمم')], 'pixabay' => [t('فيديوهات مجانية لكل الشركات'), t('صور أكثر في مكتبة الوسائط والمصمم')], 'pexels' => [t('مصدر إضافي للصور والفيديوهات')],
        'fx' => [t('مؤثرات الذهبي والنيون في عناوين التصاميم')]];
    $guide = ['pixabay' => [t('أنشئ حسابًا مجانيًّا في Pixabay وسجّل الدخول.'), t('افتح صفحة المفاتيح من الزر أدناه.'), t('انسخ المفتاح الظاهر بجوار كلمة key والصقه هنا.')],
        'pexels' => [t('سجّل الدخول في Pexels وافتح صفحة الـ API من الزر أدناه.'), t('انسخ المفتاح والصقه هنا.')],
        'smtp' => [t('بريد على الاستضافة نفسها: الخادم mail متبوعًا بنطاقك، والمنفذ 465 مع SSL، واسم المستخدم هو البريد كاملًا.'), t('Google Workspace وGmail: الخادم smtp.gmail.com، والمنفذ 587 مع TLS، وكلمة مرور تطبيق (App Password) لا كلمة مرور الحساب.'), t('Microsoft 365: الخادم smtp.office365.com، والمنفذ 587 مع TLS.')],
        'wa-agent' => [t('ثبّت Evolution API على خادمك وأنشئ جلسة للرقم.'), t('انسخ رابط الخادم واسم الجلسة ومفتاحها إلى الخانات هنا.'), t('اضغط «حفظ وربط الاستقبال» لتصل رسائل العملاء إلى الوكيل.')], 'fx' => [t('شغّل خادم المؤثرات، ثم انسخ رابطه ورمز الوصول هنا.')]];
    $stL = ['ok' => t('متصل'), 'err' => t('يحتاج مراجعة'), 'off' => t('غير متصل')]; $atF = function ($k) use ($st) { return isset($st[$k]['at']) ? t('آخر فحص: %s', fmt_date(gmdate('Y-m-d H:i:s', (int)$st[$k]['at']), 'd/m/Y H:i')) : ''; };
    $stOf = []; $n = ['ok' => 0, 'err' => 0, 'off' => 0]; foreach ($R as $k => $_) { $stOf[$k] = !$igOn[$k] ? 'off' : (isset($st[$k]) && empty($st[$k]['ok']) ? 'err' : 'ok'); $n[$stOf[$k]]++; }
    $rank = ['err' => 0, 'ok' => 1, 'off' => 2]; $ord = array_keys($R); $pos = array_flip($ord); usort($ord, function ($a, $b) use ($stOf, $rank, $pos) { return ($rank[$stOf[$a]] <=> $rank[$stOf[$b]]) ?: ($pos[$a] <=> $pos[$b]); });
    $terms = '<p class="rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm px-4 py-2.5">' . e(t('تنبيه: شروط هذه الخدمة تطلب ذكر المصدر عند عرض نتائج البحث، والشركات لا ترى اسم المصدر حاليًّا.')) . '</p>';
    ?>
    <div id="intg" class="space-y-6">
      <div class="ui-head"><p><?= e(t('اربط الخدمة مرة واحدة فتعمل لكل الشركات. المفاتيح تُخزَّن مشفّرة، ولا ترى الشركات هذه الصفحة ولا أسماء المصادر.')) ?></p>
        <?php pa_start(); ?><a href="<?= e(url('system')) ?>" class="btn-ghost"><?= ui_icon('gear', 'w-4 h-4') ?> <?= e(t('إعدادات المنصة')) ?></a><?php pa_end(); ?></div>
      <?php $qx = function ($k, $d) use ($cats, $uses) { return e(mb_strtolower($d['name'] . ' ' . $d['description'] . ' ' . $cats[$d['cat']] . ' ' . implode(' ', $uses[$k]))); };
        foreach ($ord as $k): if ($stOf[$k] !== 'err') continue; ?><div class="cnx-err" role="alert" data-alert="<?= $k ?>"><?= connector_logo($R[$k], 'w-9 h-9 text-xs') ?><div><b><?= e(t('%s يحتاج مراجعة', $R[$k]['name'])) ?></b><span><bdi><?= e((string)$st[$k]['m']) ?></bdi></span></div><button type="button" class="btn-ghost" data-open="<?= $k ?>"><?= e(t('إصلاح')) ?></button></div><?php endforeach; ?>
      <?php $base = [['smtp', t('بريد المنصة'), t('لاستعادة كلمات المرور والدعوات')], ['wa-agent', t('واتساب'), t('ليتحدث العملاء مع الوكيل')], ['pixabay', t('الفيديوهات المجانية'), t('لكل الشركات بمفتاح واحد')]]; $bn = count(array_filter($base, function ($x) use ($igOn) { return $igOn[$x[0]]; }));
        if ($bn < count($base)): ?>
      <section class="cnx-base ig-b3" aria-labelledby="cnx-bh"><header><div><h2 id="cnx-bh"><?= e(t('أكمل الأساسيات')) ?></h2><p><?= e(t('ثلاث خدمات تحتاجها كل الشركات على المنصة.')) ?></p></div><span><?= e(t('%s من %s', $bn, count($base))) ?></span></header>
        <div class="cnx-bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?= count($base) ?>" aria-valuenow="<?= $bn ?>" aria-labelledby="cnx-bh"><i style="width:<?= round($bn / count($base) * 100) ?>%"></i></div>
        <div class="cnx-steps"><?php foreach ($base as [$k, $l, $w]): $dn = $igOn[$k]; ?><button type="button" data-open="<?= $k ?>" class="<?= $dn ? 'done' : '' ?>"><i><?= ui_icon($dn ? 'check' : 'plus', 'w-3.5 h-3.5') ?></i><span><b><?= e($l) ?></b><small><?= e($dn ? t('مربوط') : $w) ?></small></span></button><?php endforeach; ?></div></section><?php endif; ?>
      <div class="cnx">
        <nav class="cnx-side" aria-label="<?= e(t('تصنيفات الخدمات')) ?>"><b><?= e(t('التصنيفات')) ?></b><div id="intg-cats"><button type="button" class="on" aria-pressed="true" data-cat=""><?= e(t('كل الخدمات')) ?><span><?= count($R) ?></span></button>
          <?php foreach ($cats as $ck => $cl): ?><button type="button" aria-pressed="false" data-cat="<?= $ck ?>"><?= e($cl) ?><span><?= count(array_filter($R, function ($d) use ($ck) { return $d['cat'] === $ck; })) ?></span></button><?php endforeach; ?></div></nav>
        <div class="cnx-main">
          <div class="cnx-tools"><div class="cnx-q"><?= ui_icon('search', 'w-4 h-4') ?><input id="intg-q" type="search" aria-label="<?= e(t('ابحث عن خدمة...')) ?>" class="input" placeholder="<?= e(t('ابحث باسم الخدمة أو بما تريد فعله…')) ?>"></div>
            <div class="cnx-seg" role="group" aria-label="<?= e(t('تصفية حسب الحالة')) ?>"><button type="button" class="on" aria-pressed="true" data-kst=""><?= e(t('الكل')) ?></button>
              <?php foreach (['ok' => t('تعمل'), 'err' => t('تحتاج انتباهًا'), 'off' => t('غير مربوطة')] as $k => $l): ?><button type="button" aria-pressed="false" data-kst="<?= $k ?>" class="k-<?= $k ?>"<?= $k === 'err' && !$n[$k] ? ' hidden' : '' ?>><?= e($l) ?><b><?= $n[$k] ?></b></button><?php endforeach; ?></div></div>
          <div id="intg-grid">
            <?php $onK = array_filter($ord, function ($k) use ($igOn) { return $igOn[$k]; }); $offK = array_diff($ord, $onK); if ($onK): ?><section class="cnx-sec"><h2><?= e(t('خدمات المنصة المربوطة')) ?></h2><div class="cnx-rows"><?php foreach ($onK as $k): $d = $R[$k]; ?>
              <button type="button" data-open="<?= $k ?>" aria-haspopup="dialog" data-cat="<?= $d['cat'] ?>" data-st="<?= $stOf[$k] ?>" data-q="<?= $qx($k, $d) ?>" class="intg-card cnx-row"><?= connector_logo($d, 'w-11 h-11 text-base') ?>
                <span class="cnx-t"><b><?= e($d['name']) ?></b><small><bdi><?= e(mb_strimwidth($d['description'], 0, 110, '…')) ?></bdi></small></span><span class="cnx-s <?= $stOf[$k] ?>" data-badge="<?= $k ?>"><?= e($stL[$stOf[$k]]) ?></span><span class="cnx-at" data-at="<?= $k ?>"><?= e($atF($k)) ?></span><span class="intg-go"><?= e(t('إدارة')) ?></span></button><?php endforeach; ?></div></section><?php endif; ?>
            <?php if ($offK): ?><section class="cnx-sec"><h2><?= e(t('خدمات يمكنك ربطها')) ?></h2><div class="cnx-grid"><?php foreach ($offK as $k): $d = $R[$k]; ?>
              <button type="button" data-open="<?= $k ?>" aria-haspopup="dialog" data-cat="<?= $d['cat'] ?>" data-st="off" data-q="<?= $qx($k, $d) ?>" class="intg-card cnx-card"><span class="cnx-ch"><?= connector_logo($d, 'w-11 h-11 text-base') ?><span><b><?= e($d['name']) ?></b><i><?= e($cats[$d['cat']]) ?></i></span></span><small><?= e($d['description']) ?></small><span class="intg-go"><?= e(t('ربط')) ?></span></button><?php endforeach; ?></div></section><?php endif; ?></div>
      <div id="intg-empty" class="hidden" role="status"><?= ui_empty(t('لا توجد خدمات مطابقة.'), t('غيّر كلمة البحث أو أزل التصفية.'), 'search', '<button type="button" class="btn-ghost" data-clear>' . e(t('عرض كل الخدمات')) . '</button>') ?></div>
        </div></div>
    </div>

    <div id="intg-overlay" class="fixed inset-0 z-[55] bg-ink-900/40 backdrop-blur-[2px] opacity-0 pointer-events-none transition-opacity duration-200"></div>
    <?php $pwf = function (string $k) { return '<div class="rounded-xl bg-ink-50 p-3"><p class="text-xs text-ink-600 mb-2">' . e(t('لتغيير الخادم أو الحساب فقط: اكتب كلمة مرورك، واكتب سر الخادم الجديد من جديد.')) . '</p>' . str_replace(' required ', ' ', admin_password_field('ap-' . $k)) . '</div>'; };
    foreach ($R as $k => $d): $on = $igOn[$k]; $t = $st[$k] ?? null; ?>
    <aside id="drawer-<?= $k ?>" role="dialog" aria-modal="true" aria-labelledby="dh-<?= $k ?>" tabindex="-1" inert class="intg-drawer fixed top-0 bottom-0 end-0 z-[60] w-full max-w-lg bg-white border-s border-ink-200 flex flex-col translate-x-full rtl:-translate-x-full">
      <div class="p-5 border-b border-ink-200 flex items-start gap-3.5"><?= connector_logo($d) ?><div class="flex-1 min-w-0"><div class="cnd-hd"><h2 id="dh-<?= $k ?>" class="font-semibold text-lg text-ink-900"><?= e($d['name']) ?></h2><span class="cnx-s <?= $stOf[$k] ?>" data-badge="<?= $k ?>"><?= e($stL[$stOf[$k]]) ?></span></div><p class="text-sm text-ink-500"><?= e($d['description']) ?></p></div>
        <button type="button" data-close class="p-2 -m-1 rounded-xl text-ink-400 hover:text-ink-900 hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
      <div class="flex-1 overflow-y-auto p-5 space-y-4">
        <?php if (!$on): ?><div class="cnx-uses"><b><?= e(t('ما الذي يعمل بعد الربط؟')) ?></b><ul><?php foreach ($uses[$k] as $u): ?><li><?= ui_icon('check', 'w-3.5 h-3.5') ?><?= e($u) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <?php if ($on): ?><div class="rounded-2xl border border-ink-200 p-4"><div class="flex flex-wrap items-center gap-3"><div class="flex-1 min-w-0"><b class="text-ink-900"><?= e(t('حالة الاتصال')) ?></b>
            <p class="ig-st <?= $stOf[$k] ?> text-xs mt-1" data-res="<?= $k ?>" aria-live="polite"><?= e(($t ? $t['m'] : t('لم يُفحص بعد'))) ?></p><p class="text-[11px] text-ink-400 mt-0.5" data-at="<?= $k ?>"><?= $t ? e(t('آخر فحص: %s', fmt_date(gmdate('Y-m-d H:i:s', (int)$t['at']), 'd/m/Y H:i'))) : '' ?></p></div>
            <button type="button" class="btn-ghost" data-test="<?= $k ?>" data-age="<?= $t ? time() - (int)$t['at'] : 999999 ?>"><?= ui_icon('refresh', 'w-4 h-4') ?> <?= e(t('اختبار الاتصال')) ?></button></div></div><?php endif; ?>
        <?php if ($k === 'openverse'): ?><p class="text-sm text-ink-600"><?= e(t('لا تحتاج إلى أي إعداد. تجدها الشركات في مكتبة الوسائط والمصمم باسم «صور مجانية».')) ?></p>
        <?php else: ?>
        <?php $gdL = function () use ($guide, $d, $k) { ?><ol class="cnd-gl"><?php foreach ($guide[$k] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ol><?php if ($d['docs']): ?><a class="btn-ghost" href="<?= e($d['docs']) ?>" target="_blank" rel="noopener"><?= e(t('فتح صفحة %s', $d['name'])) ?> <span aria-hidden="true">↗</span></a><?php endif; }; ?>
        <?php if ($on): ?><details class="cn-guide"><summary><?= e(t('خطوات الربط')) ?></summary><?php $gdL(); ?></details><?php else: ?><ol class="cnd-steps"><li><b><?= e(t('جهّز بيانات الربط')) ?></b><?php $gdL(); ?></li><li><b><?= e(t('أدخل البيانات')) ?></b><?php endif; ?>
        <form method="post" class="<?= $on ? 'rounded-2xl border border-ink-200 p-4 ' : '' ?>space-y-4" data-fx-reload><?= csrf_field() ?>
          <?php if ($k === 'pixabay' || $k === 'pexels'): echo $sec('stock_' . $k, 'API Key', $on) . $terms; ?>
            <?= $btn('stock_save', t('اختبار وربط')) ?>
          <?php elseif ($k === 'smtp'): ?>
            <?= $in('smtp_host', t('خادم SMTP'), $S('smtp_host'), 'dir="ltr" maxlength="190" placeholder="smtp.example.com"') ?>
            <div class="grid grid-cols-2 gap-3"><?= $in('smtp_port', t('المنفذ'), $S('smtp_port', '587'), 'type="number" min="1" max="65535" dir="ltr"') ?><label class="block"><span class="label"><?= e(t('التشفير')) ?></span><select name="smtp_secure" class="input" id="smtpSecure"><?php foreach (['tls' => 'TLS (587)', 'ssl' => 'SSL (465)', 'none' => t('بلا تشفير (25)')] as $x => $l): ?><option value="<?= $x ?>" <?= $S('smtp_secure', 'tls') === $x ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label></div>
            <?= $in('smtp_user', t('اسم المستخدم'), $S('smtp_user'), 'dir="ltr" autocomplete="off" maxlength="190"') . $sec('smtp_pass', t('كلمة المرور'), $S('smtp_pass') !== '', true) . $in('smtp_from', t('بريد المرسل'), $S('smtp_from'), 'type="email" dir="ltr" maxlength="190"') . $in('smtp_from_name', t('اسم المرسل'), $S('smtp_from_name'), 'maxlength="120" placeholder="' . e($S('site_name')) . '"') ?>
            <?= $pwf('smtp') ?>
            <?php if ($ml = mail_last_status()): ?><p class="text-sm <?= $ml[0] ? 'text-ink-600' : 'text-red-700' ?>"><?= e($ml[1]) ?></p><?php endif; ?>
            <?= $btn('smtp_save', t('حفظ')) ?>
            <div class="pt-4 border-t border-ink-100 space-y-3"><?= $in('test_to', t('إرسال رسالة تجربة إلى'), (string)(current_user()['email'] ?? ''), 'type="email" dir="ltr"') . $btn('smtp_test', t('حفظ وإرسال تجربة'), 'btn-ghost w-full') ?></div>
          <?php elseif ($k === 'wa-agent'): ?>
            <?= $in('wa_url', t('رابط Evolution API'), $wc['url'], 'dir="ltr" maxlength="190" placeholder="https://"') . $in('wa_instance', t('اسم الجلسة (Instance)'), $wc['instance'], 'dir="ltr" maxlength="120"') . $sec('wa_key', t('مفتاح الجلسة'), $wc['key'] !== '', true) . $in('wa_number', t('رقم الدعم على واتساب'), $wc['number'], 'dir="ltr" inputmode="tel" maxlength="30" placeholder="9665XXXXXXXX"', t('مع رمز الدولة. يظهر أيضًا في صفحة حالة طلب الشركة.')) ?>
            <details class="cn-guide"><summary><?= e(t('خيارات متقدمة')) ?></summary><div class="space-y-4 mt-3"><?= $sec('wa_evo_global', t('المفتاح العام للخادم (لربط واتساب كل مستخدم)'), $S('wa_evo_global') !== '', true) . $sec('wa_gemini', t('مفتاح Gemini لتحويل الصوت (اختياري)'), $S('wa_agent_gemini') !== '', true) . $in('wa_model', t('نموذج الذكاء الاصطناعي (OpenRouter)'), $S('wa_agent_model'), 'dir="ltr" maxlength="120"', t('اتركه فارغًا لاستخدام النموذج الافتراضي.')) . $copy(t('رابط استقبال الرسائل (سري)'), wa_agent_hook_url(), false) ?></div></details>
            <?= $pwf('wa') ?>
            <?= $btn('wa_save', t('حفظ')) . $btn('wa_hook', t('حفظ وربط الاستقبال'), 'btn-ghost w-full') ?>
          <?php else: ?>
            <?= $in('fx_render_url', t('رابط الخدمة'), $S('fx_render_url'), 'dir="ltr" maxlength="190" placeholder="https://fx.example.com"') . $sec('fx_render_token', t('رمز الوصول'), $S('fx_render_token') !== '') . $pwf('fx') . $btn('fx_save', t('حفظ')) ?>
          <?php endif; ?></form>
        <?php if (!$on): ?></li></ol><p class="cnd-safe"><?= ui_icon('lock', 'w-3.5 h-3.5') ?><?= e(t('تُحفظ المفاتيح مشفّرة ولا تظهر لأحد بعد الحفظ.')) ?></p><?php endif; ?>
        <?php if ($on): ?><form method="post" data-fx-reload data-confirm="<?= e(t('إلغاء ربط %s؟ ستتوقف الخدمة عند كل الشركات حتى تربطها من جديد.', $d['name'])) ?>"><?= csrf_field() ?><input type="hidden" name="svc" value="<?= $k ?>"><button name="action" value="off" class="text-sm text-red-600 hover:underline"><?= e(t('إلغاء الربط')) ?></button></form><?php endif; ?>
        <?php endif; ?></div>
    </aside>
    <?php endforeach; ?>
    <script<?= csp_nz() ?>>window.IG = <?= json_encode(['csrf' => csrf_token(), 'ing' => t('جارٍ اختبار الاتصال…'), 'net' => t('تعذّر الاتصال بالخادم. أعد المحاولة.'), 'at' => t('آخر فحص: %s'), 'ok' => t('متصل'), 'err' => t('يحتاج مراجعة')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/admin-intg.js?v=<?= asset_v('assets/admin-intg.js') ?>"></script>
    <?= adm_js() ?>
    <?php
});
