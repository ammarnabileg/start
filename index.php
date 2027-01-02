<?php
// /page&a=1&b=2 (سكربتات بتلزق & على الرابط النضيف): نقرا الباراميترات من الرابط الأصلي
if (preg_match('#^/[a-z0-9_]+&([^?]*)(?:\?(.*))?$#', (string)($_SERVER['REQUEST_URI'] ?? ''), $amp)) { parse_str($amp[1] . (isset($amp[2]) ? '&' . $amp[2] : ''), $ampq); foreach ($ampq as $k => $v) if ($k !== 'p') { $_GET[$k] = $v; $_REQUEST[$k] = $_REQUEST[$k] ?? $v; } }
require __DIR__ . '/app/demo/boot.php'; // وضع الديمو (/demo/...) لازم يتحدد قبل أي اتصال بقاعدة البيانات
require __DIR__ . '/app/core.php';
if (($_GET['p'] ?? '') === 'ui_js') js_shared_send(); // ملف محفوظ في المتصفح: بلا جلسة ولا قاعدة بيانات
if (($_GET['p'] ?? '') === 'co_logo') co_logo_quick(); // شعار محفوظ برابط موقّع: كذلك
require __DIR__ . '/app/zernio.php';
require __DIR__ . '/app/views/render.php';
// الأجزاء الإضافية (تحليلات، واتساب، ...): كل ملف في app/modules بيضيف دوال Zernio بتاعته
foreach (glob(__DIR__ . '/app/modules/*.php') ?: [] as $m) {
    require $m;
}

// تغيير اللغة/الوضع شغال حتى قبل التسطيب
if (($_GET['p'] ?? '') === 'pref') {
    require __DIR__ . '/app/pages/pref.php';
}

// لو البرنامج مش متسطب، روح لصفحة التسطيب
if (!is_installed()) {
    redirect('setup.php');
}

date_default_timezone_set('UTC');
// ?refresh=1 بيجيب البيانات جديدة من غير الحفظ المؤقت
if (!empty($_GET['refresh'])) { Zernio::$noCache = true; Zernio::$staleOk = ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'; }
// طلبات الأنظمة الأخرى بلا متصفح: لا يُنشأ لها ملف جلسة في كل مرة
if (in_array($_GET['p'] ?? '', ['zernio_hook', 'smsgate_hook', 'crm_hook', 'wa_agent_hook', 'crm_v', 'sitemap', 'csp_report'], true) || (($_GET['p'] ?? '') === 'tender' && !isset($_GET['go']) && !isset($_COOKIE['ZSESS']) && !isset($_COOKIE['AIPDEMO']))) $_SESSION = []; else start_session(); // زائر رابط منافسة أو روبوت: بلا جلسة، فتُحفظ الصفحة وسيطًا

try {
    db();
} catch (Throwable $t) {
    http_response_code(500);
    exit(t('<div dir="rtl" style="font-family:sans-serif;padding:40px">تعذّر الاتصال بقاعدة البيانات. راجع بياناتها أو تواصل مع الدعم الفني.</div>'));
}

/**
 * لو تم رفع نسخة جديدة (النشر التلقائي)، نطبّق تحديثات قاعدة البيانات ونحدّث
 * رقم النسخة تلقائيًا عشان الموقع يفضل شغّال من غير تدخّل يدوي.
 * لو التحديث التلقائي فشل لأي سبب، نحوّل لصفحة setup.php عشان يتدخّل المدير.
 */
if (setting('app_version') !== APP_VERSION) {
    if (!app_auto_update()) {
        redirect('setup.php');
    }
}
if (($_GET['p'] ?? '') === 'csp_report') csp_report(); // يرسله المتصفح وحده: بلا جلسة
// البيئة التجريبية: قاعدة منفصلة + توجيه خاص (بيقف بأمان لو قاعدة الديمو مش متاحة، ومفيش رجوع للإنتاج أبدًا)
if (DEMO_MODE) { require __DIR__ . '/app/demo/engine.php'; demo_route(); }

keep_restore(); // جهاز سبق دخوله: يعود وحده بعد انتهاء الجلسة أو إغلاق المتصفح
$page = preg_replace('/[^a-z_]/', '', (string)($_GET['p'] ?? 'dashboard'));
if (!isset($_GET['p']) && !current_user() && empty($_COOKIE['zin'])) $page = 'home'; // الزائر الجديد يشوف الصفحة الرئيسية
if (clean_on() && $_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['ajax']) && in_array($page, ['home', 'tender', 'ext_privacy', 'analyze', 'grow', 'lead_form', 'lp', 'crm_book', 'share', 'ad_share', 'post_view', 'crm_doc', 'crm_t', 'report_print'], true)) ob_start('clean_page');
if ($page === 'clean_check') { header('Content-Type: text/plain'); header('Cache-Control: no-store'); exit(isset($_GET['k']) && !preg_match('/index\.php/', (string)($_SERVER['REQUEST_URI'] ?? '')) ? 'clean-ok' : 'no'); } // هل يقبل الخادم الروابط المختصرة؟
security_headers($page); // سياسة المحتوى وhttps وصلاحيات المتصفح: app/csp.php
// صفحات اتدمجت في 1.7.0
$merged = ['compose_pro' => 'compose', 'inbox_pro' => 'inbox'];
// تحليلات الرسائل والتقارير بقوا أقسام جوه صفحة التحليلات (الصفحات نفسها بتشتغل جوه الصفحة الموحدة)
if (($page === 'inbox_analytics' || $page === 'reports') && $_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['embed']) && ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'iframe') {
    redirect(url($page, ['embed' => 1] + array_diff_key($_GET, ['p' => 1]))); // رجوع بعد حفظ جوه القسم: يفضل جوه الإطار
}
if (($page === 'inbox_analytics' || $page === 'reports') && $_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['embed']) && !array_diff(array_keys($_GET), ['p', 'd', 'days'])) {
    redirect(url('analytics', ['tab' => $page === 'reports' ? 'reports' : 'messages'] + array_intersect_key($_GET, ['d' => 1])));
}
if (isset($merged[$page])) {
    redirect(url($merged[$page], array_diff_key($_GET, ['p' => 1])));
}

if ($page === 'preview_exit' && $_SERVER['REQUEST_METHOD'] !== 'POST') redirect(url('team')); // رابط محفوظ أو رجوع للخلف
xl_guard($page); // جلسة قادمة من نظام خارجي: محصورة في شركتها وتنتهي بإيقاف الربط
ws_roles_expire(); // قبل أي قراءة للأدوار، ومع كل مدخل (المتصفح، والتشغيل الدوري، والربط الخارجي)

// حالة الجلسة لصفحة مفتوحة انتهت جلستها: بعد الدخول في تبويب آخر تأخذ الرمز الجديد وتكمل دون إعادة تحميل
if ($page === 'sess' && $_SERVER['REQUEST_METHOD'] === 'GET') { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); $su = current_user(); exit(json_encode($su ? ['in' => true, 'uid' => (int)$su['id'], 'ws' => current_workspace() ? (int)ws('id') : 0, 'csrf' => csrf_token()] : ['in' => false])); }
$public = ['link_api', 'link_enter', 'partner_api', 'home', 'tender', 'sitemap', 'ext_privacy', 'ext_app', 'analyze', 'grow', 'login', 'forgot', 'reset', 'email_change', 'register', 'invite', 'pref', 'cron', 'share', 'ad_share', 'quote_view', 'vendor_quote', 'vendor_link', 'post_view', 'smsgate_hook', 'zernio_hook', 'crm_hook', 'lead_form', 'crm_t', 'crm_book', 'crm_go', 'crm_v', 'crm_js', 'go', 'lp', 'manifest', 'appicon', 'mcp', 'wa_agent_hook'];
// علامة «كان مسجّل دخول» (مش سر، مجرد 1): بتتحط طول ما المستخدم داخل وبتتمسح عند الخروج.
// لو موجودة ومفيش مستخدم = الجلسة انتهت فعلًا (مش زائر جديد).
if (current_user() && empty($_COOKIE['zin'])) setcookie('zin', '1', ['expires' => time() + 31536000, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'httponly' => true, 'samesite' => 'Lax']);
if (!in_array($page, $public, true) && !current_user() && !is_file(__DIR__ . '/app/pages/' . $page . '.php')) { require __DIR__ . '/app/pages/not_found.php'; exit; } // رابط خاطئ لزائر: 404، لا صفحة الدخول
if (!in_array($page, $public, true) && !current_user()) {
    // الجلسة انتهت: نقول له السبب ونرجعه لنفس الصفحة بعد الدخول
    // طلبات الخلفية (fetch / ajax / POST من الصفحة) لا تُحفظ صفحةً للرجوع إليها، ولا تستهلك علامة انتهاء الجلسة: نردّ JSON فقط
    $json = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'json') !== false || !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || !empty($_SERVER['HTTP_X_FX']);
    // فتح الرابط في تبويب (تنقّل صريح من المتصفح) ليس طلب خلفية حتى لو كان رابط ajax: نحوّله لصفحة الدخول بدل عرض JSON خام
    $nav = ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '') === 'navigate'; // وضع navigate لا يستطيع أي سكربت تزويره، فهو تحميل صفحة حقيقي مهما كانت بقية الترويسات (تطبيق مثبَّت، إضافات المتصفح)
    $bg = !$nav && ($json || isset($_GET['ajax']) || (($_SERVER['HTTP_SEC_FETCH_MODE'] ?? 'navigate') !== 'navigate') || (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'document') !== 'document'));
    if ($bg && ($_SERVER['REQUEST_METHOD'] !== 'POST' || $json)) { http_response_code(401); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => t('انتهت جلستك، سجّل الدخول مرة أخرى للمتابعة.'), 'login' => true], JSON_UNESCAPED_UNICODE)); }
    if (!empty($_COOKIE['zin']) && $page !== 'logout') {
        setcookie('zin', '', ['expires' => time() - 3600, 'path' => '/']);
        flash('info', t('انتهت جلستك، سجّل الدخول مرة أخرى للمتابعة.'));
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['ajax'])) $_SESSION['after_login'] = 'index.php?' . http_build_query($_GET);
    }
    if ($page === 'workspaces' && is_string($_GET['iv'] ?? null)) $_SESSION['after_login'] = 'index.php?' . http_build_query(['p' => 'workspaces', 'iv' => $_GET['iv']]); // رابط دعوة من البريد: يُفتح بعد الدخول
    redirect(url('login'));
}

// جلسة فُتحت قبل ميزة الأجهزة، أو عاد بها المدير من حساب آخر: تُسجَّل جهازًا مفتوحًا دون إخراج صاحبها
if (empty($_SESSION['sk']) && empty($_SESSION['impersonator']) && !in_array($page, $public, true) && ($cu = current_user())) sess_open((int)$cu['id']);

if (current_user() && !in_array($page, ['logout', 'link_enter'], true)) keep_sync();

// لوحة إدارة النظام لمدير النظام بس
$adminPages = ['system', 'admin_integrations', 'admin', 'admin_workspaces', 'admin_users', 'admin_activity', 'admin_compare', 'styleguide', 'admin_wa', 'admin_partners', 'admin_links'];
if (in_array($page, $adminPages, true) && !is_admin()) {
    redirect(url('dashboard'));
}

if (is_admin() && empty($_SESSION['impersonator']) && !empty($_SERVER['HTTP_HOST'])) { // العنوان الحقيقي للمنصة (روابط الإيميلات)
    $sbNow = base_url(); $sbOld = (string)setting('site_base', ''); $loc = function ($u) { $h = (string)parse_url($u, PHP_URL_HOST); return $h === '' || $h === 'localhost' || filter_var($h, FILTER_VALIDATE_IP) || strpos($h, '.') === false; };
    // يتحدّث لو فاضي، أو القديم http والحالي https، أو القديم محلي/IP والحالي دومين حقيقي
    if ($sbOld === '' || ($sbOld !== $sbNow && ((strpos($sbOld, 'http://') === 0 && strpos($sbNow, 'https://') === 0) || ($loc($sbOld) && !$loc($sbNow))))) save_setting('site_base', $sbNow); }
// وضع الصيانة: الموقع مقفول على الكل ما عدا مديري النظام
if (current_user() && !is_admin() && empty($_SESSION['impersonator']) && setting('maintenance', '0') === '1' && $page !== 'logout') {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json') !== false) { http_response_code(503); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => setting('maintenance_message', '') ?: t('المنصة في وضع الصيانة الآن. حاول بعد قليل.')], JSON_UNESCAPED_UNICODE)); }
    auth_page(t('وضع الصيانة'), function () {
        echo '<p class="text-center text-sm text-ink-600">' . e(setting('maintenance_message', '') ?: t('المنصة في وضع الصيانة دلوقتي. جرب بعد شوية.')) . '</p>';
        echo '<form method="post" action="' . e(url('logout')) . '">' . csrf_field() . '<button class="btn-ghost w-full">' . e(t('تسجيل خروج')) . '</button></form>';
    });
}

// الويبهوك جاي من موبايل/سيرفر بره ومحمي بتوكن وتوقيع، مش بـ CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $page !== 'smsgate_hook' && $page !== 'zernio_hook' && $page !== 'crm_hook' && $page !== 'crm_t' && $page !== 'lead_form' && $page !== 'quote_view' && $page !== 'vendor_quote' && $page !== 'vendor_link' && $page !== 'crm_book' && $page !== 'lp' && $page !== 'mcp' && $page !== 'partner_api' && $page !== 'link_api' && $page !== 'wa_agent_hook') {
    check_csrf();
    pv_guard($page);
}

// كل الصفحات بتشتغل جوه شركة. لو مالوش شركات، يروح صفحة الشركات (ينشئ واحدة أو يوافق على دعوة)
$noWorkspacePages = ['link_api', 'link_enter', 'admin_links', 'partner_api', 'admin_partners', 'link_wa', 'wa_agent_hook', 'home', 'tender', 'sitemap', 'ext_privacy', 'ext_app', 'analyze', 'grow', 'login', 'forgot', 'reset', 'email_change', 'register', 'invite', 'pref', 'cron', 'share', 'ad_share', 'quote_view', 'vendor_quote', 'vendor_link', 'post_view', 'smsgate_hook', 'zernio_hook', 'crm_hook', 'lead_form', 'crm_t', 'crm_book', 'crm_go', 'crm_v', 'crm_js', 'go', 'lp', 'manifest', 'appicon', 'mcp', 'logout', 'workspaces', 'switch', 'account', 'ws_status', 'system', 'admin_integrations', 'admin', 'admin_workspaces', 'admin_users', 'admin_activity', 'admin_compare', 'styleguide', 'impersonate_stop'];
// أول خطوة لكل مستخدم لم يربط واتساب: تظهر عند فتح الرئيسية أو صفحة الشركات، ويمكن تخطيها
if (in_array($page, ['dashboard', 'workspaces'], true) && $_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['ajax']) && empty($_SERVER['HTTP_X_REQUESTED_WITH']) && stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html') !== false && wr_step_due()) {
    if (empty($_SESSION['after_login'])) $_SESSION['after_login'] = 'index.php?' . http_build_query(['p' => $page] + $_GET);
    redirect(url('link_wa'));
}
if (!in_array($page, $noWorkspacePages, true) && !current_workspace()) {
    redirect(url('workspaces'));
}

// مشهد الوكلاء في كل تبويب يبقى على شركة ذلك التبويب، ولو فُتحت شركة أخرى في تبويب ثانٍ
if ($page === 'dashboard' && current_user() && in_array($_GET['ajax'] ?? '', ['aiteam', 'desk'], true)) adk_bind((int)in_str($_GET, 'w', 12));
// بوابة الوصول (deny-by-default): أي صفحة تشغيلية لازم شركتها تكون معتمدة + اشتراكها سليم + مش موقوفة.
// الفرض في السيرفر مش بإخفاء الواجهة بس — بيغطي الروابط المباشرة و AJAX. استثناء المدير وقت دخوله المؤقت (مسجّل).
if (!in_array($page, $noWorkspacePages, true) && ($cwGate = current_workspace())) {
    $adminEnter = is_admin() && !empty($_SESSION['admin_enter'][(int)$cwGate['id']]);
    if (!$adminEnter) {
        $gate = ws_access_state($cwGate);
        if (!$gate['ok']) {
            $wantsJson = stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json') !== false
                || !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || !empty($_SERVER['HTTP_X_WS_ID'])
                || isset($_POST['ajax']) || isset($_GET['ajax']);
            if ($wantsJson) { http_response_code(403); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => $gate['label'], 'ws_blocked' => $gate['reason']], JSON_UNESCAPED_UNICODE)); }
            flash('info', $gate['label']);
            redirect(url('ws_status', ['id' => (int)$cwGate['id']]));
        }
    }
}

// شركة تُلزم فريقها بالتحقق بخطوتين: بعد المهلة يُفعَّل من «حسابي» أولًا، في الخادم لا بالواجهة
if (!in_array($page, $noWorkspacePages, true) && ($tn = tfa_need()) && $tn['late']) {
    $tm = t('شركتك تُلزم فريقها بالتحقق بخطوتين. فعّله في حسابك لتكمل العمل.');
    if (stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json') !== false || !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || !empty($_SERVER['HTTP_X_WS_ID']) || isset($_POST['ajax']) || isset($_GET['ajax'])) { http_response_code(403); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => $tm, 'tfa' => true], JSON_UNESCAPED_UNICODE)); }
    flash('info', $tm); redirect(url('account') . '#acx-2fa');
}

// تبويبين على شركتين: الصفحة بتبعت رقم الشركة اللي اتفتحت عليها (X-WS-Id أو _ws)، ولو الشركة اتغيرت من تبويب تاني بنرفض بدل ما نحفظ في الشركة الغلط
if ($_SERVER['REQUEST_METHOD'] === 'POST' && current_workspace() && !in_array($page, ['switch', 'workspaces', 'pref', 'logout', 'login'], true)) {
    $sentWs = (string)($_POST['_ws'] ?? ($_SERVER['HTTP_X_WS_ID'] ?? ''));
    if ($sentWs !== '' && ctype_digit($sentWs) && (int)$sentWs !== (int)ws('id')) {
        $msg = t('تم تغيير الشركة المفتوحة من تبويب آخر. حدّث الصفحة ثم أعد المحاولة؛ لم يُحفظ أي شيء.');
        $wantsJson = stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json') !== false || !empty($_SERVER['HTTP_X_WS_ID']) || isset($_POST['ajax']);
        if ($wantsJson) { http_response_code(409); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE)); }
        flash('error', $msg); redirect(url($page));
    }
}

// والقراءة من الخلفية كذلك: تبويب مفتوح على شركة لا يعرض نتائج شركة أخرى تحت اسمها
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($gw = (string)($_SERVER['HTTP_X_WS_ID'] ?? '')) !== '' && ctype_digit($gw) && !in_array($page, $noWorkspacePages, true) && current_workspace() && (int)$gw !== (int)ws('id')) {
    http_response_code(409); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    exit(json_encode(['ok' => false, 'ws_changed' => true, 'error' => t('فُتحت شركة أخرى في تبويب آخر. حدّث الصفحة لتكمل.')], JSON_UNESCAPED_UNICODE));
}

// قسم مقفول للشركة دي
// مكتبة الوسائط بتخدم الصور والرفع لباقي الصفحات (المنشورات، المصمم، الجماعي)، فقفلها بيقفل صفحتها بس
$mediaSvc = $page === 'media' && (isset($_GET['file']) || isset($_GET['ajax']) || $_SERVER['REQUEST_METHOD'] === 'POST');
if (current_workspace() && !$mediaSvc && !module_enabled(page_module($page))) {
    flash('error', t('القسم ده مقفول للشركة دي. صاحب الشركة يقدر يفتحه من الإعدادات.'));
    redirect(url('dashboard'));
}

// الصلاحيات: كل صفحة ليها صلاحية مطلوبة حسب دور المستخدم في الشركة
$need = page_permission($page);
if ($page === 'ai_task' && ($_GET['img'] ?? '') !== '' && $_SERVER['REQUEST_METHOD'] === 'GET') $need = null; // صورة من مكتبة الشركة: الصفحة نفسها تفحص صلاحية المنشورات
if ($need !== null && current_workspace() && !can($need)) {
    if ($page === 'ai_task' || (in_array($page, ['mail', 'ms_teams', 'ms_drive', 'ms_copilot'], true) && ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['ajax']) || isset($_GET['panel'])))) { http_response_code(403); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['error' => t('لا تملك صلاحية هذا الإجراء. اطلبها من مالك الشركة.')], JSON_UNESCAPED_UNICODE)); }
    flash('error', t('مالكش صلاحية تفتح الصفحة دي. اطلبها من صاحب الشركة.'));
    redirect(url('dashboard'));
}

// لغة الشركة الأولى (للنماذج العامة والمهام التلقائية): تُثبَّت مرة واحدة، مع طلب حفظ اجتاز CSRF وبوابة الشركة والصلاحيات، لا مع فتح صفحة.
// بعدها تُغيَّر من الإعدادات فقط. دخول مدير المنصة أو الدخول بحساب مستخدم آخر لا يثبّتها
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !in_array($page, $noWorkspacePages, true) && $page !== 'settings' && !empty($_COOKIE['lang']) && current_user() && ($cw = current_workspace()) && empty($cw['__admin_enter']) && empty($_SESSION['impersonator']) && can('settings.manage')) {
    if ((string)setting('ws_lang_' . (int)$cw['id'], '') === '') save_setting('ws_lang_' . (int)$cw['id'], $_COOKIE['lang'] === 'ar' ? 'ar' : 'en');
}

$file = __DIR__ . '/app/pages/' . $page . '.php';
if (!is_file($file)) {
    http_response_code(404);
    $page = 'not_found';
    $file = __DIR__ . '/app/pages/not_found.php';
}

if (!empty($_FILES)) { require_once __DIR__ . '/app/upload_shrink.php'; try { upload_shrink_all(); } catch (Throwable $e) {} }
// فريق الوكلاء: نبضة حضور — بتفضّل تشعّل وكيل الصفحة طول ما أنت فيها
if (isset($_GET['aiping']) && current_workspace() && function_exists('ai_team_touch')) {
    try { ai_team_touch((int)ws('id'), $page); } catch (Throwable $e) {}
    http_response_code(204); exit;
}
// دخول صفحة أي فانكشن بيشعّل وكيله فورًا
if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['ajax']) && current_workspace() && function_exists('ai_team_touch')) {
    try { ai_team_touch((int)ws('id'), $page); } catch (Throwable $e) {}
}
require $file;
