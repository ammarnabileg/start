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
        case 'fx': [$u] = cpl_fx_cfg(); $ch = net_curl_init($u); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_NOBODY => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6]); curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); if (!$c || $c >= 500) throw new RuntimeException(t('الخادم لا يستجيب.')); return t('الخادم يستجيب');
    }
    throw new RuntimeException(t('إجراء غير معروف.'));
};
$igOn = ['openverse' => true, 'pixabay' => stock_key('pixabay') !== '', 'pexels' => stock_key('pexels') !== '', 'smtp' => (bool)smtp_platform_config(), 'wa-agent' => wa_agent_ready(), 'ms' => uc_ms_ready(), 'fx' => (string)setting('fx_render_url', '') !== ''];

$igJson = function (array $a) { header('Content-Type: application/json; charset=utf-8'); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test') {
    $k = in_str($_POST, 'svc', 20); if (empty($igOn[$k]) || $k === 'ms') $igJson(['ok' => false, 'error' => t('إجراء غير معروف.')]);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    try { $r = ['ok' => true, 'info' => $igTest($k)]; } catch (Throwable $e) { error_log('intg test ' . $k . ': ' . $e->getMessage()); $r = ['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 200)]; }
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
    $cats = ['media' => t('الصور والفيديو'), 'comm' => t('التواصل'), 'tools' => t('الدخول والتصميم')];
    $R = [
        'smtp' => ['name' => t('البريد (SMTP)'), 'logo' => '@', 'color' => '#2563EB', 'cat' => 'comm', 'description' => t('يرسل التقارير والتنبيهات وروابط استعادة كلمة المرور لكل الشركات.'), 'docs' => ''],
        'wa-agent' => ['name' => t('واتساب (Evolution)'), 'logo' => 'W', 'color' => '#1FA855', 'cat' => 'comm', 'description' => t('الرقم الذي يراسله العملاء ليتحدثوا مع الوكيل بالنص أو بالصوت، ويعمل عبر Evolution API.'), 'docs' => 'https://doc.evolution-api.com/'],
        'openverse' => ['name' => 'Openverse', 'logo' => 'O', 'color' => '#C52B9B', 'cat' => 'media', 'description' => t('صور مجانية من الملكية العامة وCC0. تعمل دون مفتاح ولا تتطلب ذكر المصدر.'), 'docs' => ''],
        'pixabay' => ['name' => 'Pixabay', 'logo' => 'P', 'color' => '#0A9E5C', 'cat' => 'media', 'description' => t('يضيف الفيديوهات المجانية والمزيد من الصور لكل الشركات بمفتاح مجاني.'), 'docs' => 'https://pixabay.com/api/docs/'],
        'pexels' => ['name' => 'Pexels', 'logo' => 'Px', 'color' => '#05A081', 'cat' => 'media', 'description' => t('مصدر إضافي للصور والفيديوهات المجانية، إن كان لديك مفتاح.'), 'docs' => 'https://www.pexels.com/api/'],
        'ms' => ['name' => 'Microsoft', 'logo' => 'M', 'color' => '#0F6CBD', 'cat' => 'tools', 'description' => t('يتيح لكل موظف ربط بريده بتسجيل الدخول بدل كلمة المرور.'), 'docs' => 'https://entra.microsoft.com/'],
        'fx' => ['name' => t('خدمة مؤثرات النص'), 'logo' => 'Fx', 'color' => '#7C3AED', 'cat' => 'tools', 'description' => t('خادم يرسم عناوين التصاميم بمؤثرات مثل الذهبي والنيون. اتركه فارغًا لاستخدام الرسم الأساسي.'), 'docs' => ''],
    ];
    $stOf = []; $n = ['ok' => 0, 'err' => 0, 'off' => 0]; foreach ($R as $k => $_) { $stOf[$k] = !$igOn[$k] ? 'off' : (isset($st[$k]) && empty($st[$k]['ok']) ? 'err' : 'ok'); $n[$stOf[$k]]++; }
    $rank = ['err' => 0, 'ok' => 1, 'off' => 2]; $ord = array_keys($R); $pos = array_flip($ord); usort($ord, function ($a, $b) use ($stOf, $rank, $pos) { return ($rank[$stOf[$a]] <=> $rank[$stOf[$b]]) ?: ($pos[$a] <=> $pos[$b]); });
    $terms = '<p class="rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm px-4 py-2.5">' . e(t('تنبيه: شروط هذه الخدمة تطلب ذكر المصدر عند عرض نتائج البحث، والشركات لا ترى اسم المصدر حاليًّا.')) . '</p>';
    ?>
    <div id="intg" class="space-y-6">
      <div class="ui-head"><p><?= e(t('اربط الخدمة مرة واحدة فتعمل لكل الشركات. المفاتيح تُخزَّن مشفّرة، ولا ترى الشركات هذه الصفحة ولا أسماء المصادر.')) ?></p>
        <a href="<?= e(url('system')) ?>" class="btn-ghost"><?= ui_icon('gear', 'w-4 h-4') ?> <?= e(t('إعدادات المنصة')) ?></a></div>
      <div class="ui-kpis ig-k3" role="group" aria-label="<?= e(t('تصفية حسب الحالة')) ?>">
        <?php foreach (['ok' => t('تعمل'), 'err' => t('تحتاج انتباهًا'), 'off' => t('غير مربوطة')] as $k => $l): ?><button type="button" class="ui-kpi<?= $k === 'err' && $n[$k] ? ' ix-bad' : '' ?>" aria-pressed="false" data-kst="<?= $k ?>"><span><?= e($l) ?></span><b><?= $n[$k] ?></b></button><?php endforeach; ?></div>
      <div class="flex flex-wrap items-center gap-3">
        <div class="relative flex-1 min-w-[220px] max-w-md"><?= ui_icon('search', 'w-4 h-4 absolute start-3.5 top-1/2 -translate-y-1/2 text-ink-400') ?><input id="intg-q" type="search" aria-label="<?= e(t('ابحث عن خدمة...')) ?>" class="input !mt-0 ps-10" placeholder="<?= e(t('ابحث عن خدمة...')) ?>"></div>
        <div class="flex gap-2 overflow-x-auto" id="intg-cats"><button type="button" class="chip on" aria-pressed="true" data-cat=""><?= e(t('الكل')) ?> <span class="text-ink-400"><?= count($R) ?></span></button>
          <?php foreach ($cats as $ck => $cl): ?><button type="button" class="chip" aria-pressed="false" data-cat="<?= $ck ?>"><?= e($cl) ?> <span class="text-ink-400"><?= count(array_filter($R, function ($d) use ($ck) { return $d['cat'] === $ck; })) ?></span></button><?php endforeach; ?></div></div>
      <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4" id="intg-grid">
        <?php foreach ($ord as $k): $d = $R[$k]; $o = $stOf[$k]; ?>
          <button type="button" data-open="<?= $k ?>" aria-haspopup="dialog" data-cat="<?= $d['cat'] ?>" data-st="<?= $o ?>" data-q="<?= e(mb_strtolower($d['name'] . ' ' . $d['description'] . ' ' . $cats[$d['cat']])) ?>" class="intg-card group card p-5 text-start relative">
            <div class="flex items-start gap-3.5"><?= connector_logo($d) ?><div class="flex-1 min-w-0"><b class="text-ink-900 intg-nm" dir="auto"><?= e($d['name']) ?></b><div class="text-xs text-ink-400 mt-0.5"><?= e($cats[$d['cat']]) ?></div></div></div>
            <p class="text-sm text-ink-500 mt-3 line-clamp-2 min-h-[2.5rem]"><?= e($d['description']) ?></p>
            <div class="mt-4 pt-3 border-t border-ink-100 flex items-center justify-between gap-2 text-xs"><span data-badge="<?= $k ?>" class="ig-st <?= $o ?>"><?= e(['ok' => $k === 'ms' ? t('مضبوط') : t('متصل'), 'err' => t('يحتاج مراجعة'), 'off' => t('غير متصل')][$o]) ?></span>
              <span class="intg-go <?= $o === 'off' ? 'pri' : '' ?>"><?= e($o === 'off' ? t('ربط') : t('إدارة')) ?></span></div>
          </button>
        <?php endforeach; ?></div>
      <div id="intg-empty" class="hidden" role="status"><?= ui_empty(t('لا توجد خدمات مطابقة.'), t('غيّر كلمة البحث أو أزل التصفية.'), 'search', '<button type="button" class="btn-ghost" data-clear>' . e(t('عرض كل الخدمات')) . '</button>') ?></div>
    </div>

    <div id="intg-overlay" class="fixed inset-0 z-[55] bg-ink-900/40 backdrop-blur-[2px] opacity-0 pointer-events-none transition-opacity duration-200"></div>
    <?php foreach ($R as $k => $d): $on = $igOn[$k]; $t = $st[$k] ?? null; ?>
    <aside id="drawer-<?= $k ?>" role="dialog" aria-modal="true" aria-labelledby="dh-<?= $k ?>" tabindex="-1" inert class="intg-drawer fixed top-0 bottom-0 end-0 z-[60] w-full max-w-lg bg-white border-s border-ink-200 flex flex-col translate-x-full rtl:-translate-x-full">
      <div class="p-5 border-b border-ink-200 flex items-start gap-3.5"><?= connector_logo($d) ?><div class="flex-1 min-w-0"><h2 id="dh-<?= $k ?>" class="font-semibold text-lg text-ink-900"><?= e($d['name']) ?></h2><p class="text-sm text-ink-500"><?= e($d['description']) ?></p></div>
        <button type="button" data-close class="p-2 -m-1 rounded-xl text-ink-400 hover:text-ink-900 hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
      <div class="flex-1 overflow-y-auto p-5 space-y-4">
        <?php if ($on): ?><div class="rounded-2xl border border-ink-200 p-4"><div class="flex flex-wrap items-center gap-3"><div class="flex-1 min-w-0"><b class="text-ink-900"><?= e(t('حالة الاتصال')) ?></b>
            <p class="ig-st <?= $stOf[$k] ?> text-xs mt-1" data-res="<?= $k ?>" aria-live="polite"><?= e($k === 'ms' ? t('القيم محفوظة. يكتمل التحقق عند أول تسجيل دخول لموظف.') : ($t ? $t['m'] : t('لم يُفحص بعد'))) ?></p><?php if ($k !== 'ms'): ?><p class="text-[11px] text-ink-400 mt-0.5" data-at="<?= $k ?>"><?= $t ? e(t('آخر فحص: %s', fmt_date(gmdate('Y-m-d H:i:s', (int)$t['at']), 'd/m/Y H:i'))) : '' ?></p><?php endif; ?></div>
            <?php if ($k !== 'ms'): ?><button type="button" class="btn-ghost" data-test="<?= $k ?>" data-age="<?= $t ? time() - (int)$t['at'] : 999999 ?>"><?= ui_icon('refresh', 'w-4 h-4') ?> <?= e(t('اختبار الاتصال')) ?></button><?php endif; ?></div></div><?php endif; ?>
        <?php if ($k === 'openverse'): ?><p class="text-sm text-ink-600"><?= e(t('لا تحتاج إلى أي إعداد. تجدها الشركات في مكتبة الوسائط والمصمم باسم «صور مجانية».')) ?></p>
        <?php else: ?>
        <form method="post" class="rounded-2xl border border-ink-200 p-4 space-y-4" data-fx-reload><?= csrf_field() ?>
          <?php if ($k === 'pixabay' || $k === 'pexels'): echo $sec('stock_' . $k, 'API Key', $on) . $terms; ?>
            <?php if ($k === 'pixabay'): ?><details class="cn-guide" <?= $on ? '' : 'open' ?>><summary><?= e(t('كيف أحصل على المفتاح؟')) ?></summary><ol><li><?= e(t('أنشئ حسابًا مجانيًّا في Pixabay وسجّل الدخول.')) ?></li><li><?= e(t('افتح صفحة المفاتيح من الرابط أسفل هذه النافذة.')) ?></li><li><?= e(t('انسخ المفتاح الظاهر بجوار كلمة key والصقه هنا.')) ?></li></ol></details><?php endif; ?>
            <?= $btn('stock_save', t('اختبار وربط')) ?>
          <?php elseif ($k === 'smtp'): ?>
            <?= $in('smtp_host', t('خادم SMTP'), $S('smtp_host'), 'dir="ltr" maxlength="190" placeholder="smtp.example.com"') ?>
            <div class="grid grid-cols-2 gap-3"><?= $in('smtp_port', t('المنفذ'), $S('smtp_port', '587'), 'type="number" min="1" max="65535" dir="ltr"') ?><label class="block"><span class="label"><?= e(t('التشفير')) ?></span><select name="smtp_secure" class="input" id="smtpSecure"><?php foreach (['tls' => 'TLS (587)', 'ssl' => 'SSL (465)', 'none' => t('بلا تشفير (25)')] as $x => $l): ?><option value="<?= $x ?>" <?= $S('smtp_secure', 'tls') === $x ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label></div>
            <?= $in('smtp_user', t('اسم المستخدم'), $S('smtp_user'), 'dir="ltr" autocomplete="off" maxlength="190"') . $sec('smtp_pass', t('كلمة المرور'), $S('smtp_pass') !== '', true) . $in('smtp_from', t('بريد المرسل'), $S('smtp_from'), 'type="email" dir="ltr" maxlength="190"') . $in('smtp_from_name', t('اسم المرسل'), $S('smtp_from_name'), 'maxlength="120" placeholder="' . e($S('site_name')) . '"') ?>
            <details class="cn-guide"><summary><?= e(t('من أين أحصل على هذه البيانات؟')) ?></summary><ol><li><?= e(t('بريد على الاستضافة نفسها: الخادم mail متبوعًا بنطاقك، والمنفذ 465 مع SSL، واسم المستخدم هو البريد كاملًا.')) ?></li><li><?= e(t('Google Workspace وGmail: الخادم smtp.gmail.com، والمنفذ 587 مع TLS، وكلمة مرور تطبيق (App Password) لا كلمة مرور الحساب.')) ?></li><li><?= e(t('Microsoft 365: الخادم smtp.office365.com، والمنفذ 587 مع TLS.')) ?></li></ol></details>
            <?= $btn('smtp_save', t('حفظ')) ?>
            <div class="pt-4 border-t border-ink-100 space-y-3"><?= $in('test_to', t('إرسال رسالة تجربة إلى'), (string)(current_user()['email'] ?? ''), 'type="email" dir="ltr"') . $btn('smtp_test', t('حفظ وإرسال تجربة'), 'btn-ghost w-full') ?></div>
          <?php elseif ($k === 'wa-agent'): ?>
            <?= $in('wa_url', t('رابط Evolution API'), $wc['url'], 'dir="ltr" maxlength="190" placeholder="https://"') . $in('wa_instance', t('اسم الجلسة (Instance)'), $wc['instance'], 'dir="ltr" maxlength="120"') . $sec('wa_key', t('مفتاح الجلسة'), $wc['key'] !== '', true) . $in('wa_number', t('رقم الدعم على واتساب'), $wc['number'], 'dir="ltr" inputmode="tel" maxlength="30" placeholder="9665XXXXXXXX"', t('مع رمز الدولة. يظهر أيضًا في صفحة حالة طلب الشركة.')) ?>
            <details class="cn-guide"><summary><?= e(t('خيارات متقدمة')) ?></summary><div class="space-y-4 mt-3"><?= $sec('wa_evo_global', t('المفتاح العام للخادم (لربط واتساب كل مستخدم)'), $S('wa_evo_global') !== '', true) . $sec('wa_gemini', t('مفتاح Gemini لتحويل الصوت (اختياري)'), $S('wa_agent_gemini') !== '', true) . $in('wa_model', t('نموذج الذكاء الاصطناعي (OpenRouter)'), $S('wa_agent_model'), 'dir="ltr" maxlength="120"', t('اتركه فارغًا لاستخدام النموذج الافتراضي.')) . $copy(t('رابط استقبال الرسائل (سري)'), wa_agent_hook_url(), false) ?></div></details>
            <?= $btn('wa_save', t('حفظ')) . $btn('wa_hook', t('حفظ وربط الاستقبال'), 'btn-ghost w-full') ?>
          <?php elseif ($k === 'ms'): ?>
            <ol class="ig-steps">
              <li><b><?= e(t('افتح صفحة تسجيل التطبيقات')) ?></b><p><?= e(t('سجّل الدخول بحساب عمل من Microsoft 365، ثم اضغط New registration.')) ?></p><a class="btn-ghost" target="_blank" rel="noopener" href="https://entra.microsoft.com/#view/Microsoft_AAD_RegisteredApps/ApplicationsListBlade"><?= e(t('فتح Microsoft Entra')) ?></a></li>
              <li><b><?= e(t('اكتب الاسم واختر نوع الحسابات')) ?></b><p><?= e(t('الاسم: اسم منصتك. وفي Supported account types اختر الخيار الذي يشمل كل المؤسسات والحسابات الشخصية (Personal Microsoft accounts).')) ?></p></li>
              <li><b><?= e(t('أضف عنوان الرجوع')) ?></b><p><?= e(t('في Redirect URI اختر Web، والصق هذا العنوان، ثم اضغط Register.')) ?></p><?= $copy('Redirect URI', uc_ms_redirect(), true) ?></li>
              <li><b><?= e(t('انسخ معرّف التطبيق')) ?></b><p><?= e(t('من صفحة Overview انسخ Application (client) ID.')) ?></p><?= $in('ms_client_id', 'Application (client) ID', $S('ms_client_id'), 'dir="ltr" maxlength="80" placeholder="00000000-0000-0000-0000-000000000000"') ?></li>
              <li><b><?= e(t('أنشئ الرمز السري')) ?></b><p><?= e(t('من Certificates & secrets اضغط New client secret، ثم انسخ خانة Value فورًا لأنها تظهر مرة واحدة. لا تنسخ Secret ID.')) ?></p><?= $sec('ms_client_secret', 'Client secret (Value)', $S('ms_client_secret') !== '') ?></li>
              <li><b><?= e(t('أضف صلاحيات البريد')) ?></b><p><?= e(t('من API permissions اختر Microsoft Graph ثم Delegated permissions، وأضف:')) ?> <code dir="ltr">Mail.Send, Mail.Read, User.Read, offline_access</code></p></li>
            </ol>
            <details class="cn-guide"><summary><?= e(t('خيارات متقدمة')) ?></summary><div class="mt-3"><?= $in('ms_tenant', t('Tenant ID (اختياري)'), $S('ms_tenant'), 'dir="ltr" placeholder="common" maxlength="80"', t('اتركه فارغًا ليعمل مع كل الحسابات.')) ?></div></details>
            <p class="text-xs text-ink-500"><?= e(t('للرمز السري تاريخ انتهاء تختاره عند إنشائه. جدّده قبل ذلك حتى لا يتوقف الإرسال. وقد تطلب بعض الشركات موافقة مسؤولها قبل أول ربط.')) ?></p>
            <?= $btn('ms_save', t('حفظ وتفعيل')) ?>
          <?php else: ?>
            <?= $in('fx_render_url', t('رابط الخدمة'), $S('fx_render_url'), 'dir="ltr" maxlength="190" placeholder="https://fx.example.com"') . $sec('fx_render_token', t('رمز الوصول'), $S('fx_render_token') !== '') . $btn('fx_save', t('حفظ')) ?>
          <?php endif; ?></form>
        <?php if ($on): ?><form method="post" data-fx-reload data-confirm="<?= e(t('إلغاء ربط %s؟ ستتوقف الخدمة عند كل الشركات حتى تربطها من جديد.', $d['name'])) ?>"><?= csrf_field() ?><input type="hidden" name="svc" value="<?= $k ?>"><button name="action" value="off" class="text-sm text-red-600 hover:underline"><?= e(t('إلغاء الربط')) ?></button></form><?php endif; ?>
        <?php endif; ?></div>
      <?php if ($d['docs']): ?><div class="p-4 border-t border-ink-200 text-sm"><a href="<?= e($d['docs']) ?>" target="_blank" rel="noopener" class="link"><?= e($d['cat'] === 'media' ? t('احصل على المفتاح') : t('فتح موقع الخدمة')) ?></a></div><?php endif; ?>
    </aside>
    <?php endforeach; ?>
    <script>window.IG = <?= json_encode(['csrf' => csrf_token(), 'ing' => t('جارٍ اختبار الاتصال…'), 'net' => t('تعذّر الاتصال بالخادم. أعد المحاولة.'), 'at' => t('آخر فحص: %s'), 'ok' => t('متصل'), 'err' => t('يحتاج مراجعة')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/admin-intg.js?v=<?= asset_v('assets/admin-intg.js') ?>"></script>
    <?= adm_js() ?>
    <?php
});
