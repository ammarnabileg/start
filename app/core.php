<?php
/**
 * الأساسيات: الاتصال بقاعدة البيانات، الجلسة، الحماية، الإعدادات.
 */

if (!defined('DEMO_MODE')) define('DEMO_MODE', false); // بيتحدد في app/demo/boot.php لطلبات /demo بس
if (!defined('DEMO_BASE')) define('DEMO_BASE', '/demo/app');
require_once __DIR__ . '/version.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/net.php';
require_once __DIR__ . '/ws_purge.php';
require_once __DIR__ . '/thumb.php';
require_once __DIR__ . '/connectors.php';
require_once __DIR__ . '/navigation.php';
require_once __DIR__ . '/platforms.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/countries.php';
require_once __DIR__ . '/ai.php';
require_once __DIR__ . '/ai_presets.php';
require_once __DIR__ . '/ai_context.php';
require_once __DIR__ . '/ai_jobs.php';
require_once __DIR__ . '/ai_kb.php';
require_once __DIR__ . '/campaigns.php';
require_once __DIR__ . '/inbox_team.php';
require_once __DIR__ . '/views/ai_settings.php';
require_once __DIR__ . '/mailer.php';

define('ROOT_DIR', dirname(__DIR__));
// التخزين: الديمو ليه مجلد منفصل تمامًا (ميديا/كاش/ملفات الشركات) عشان أرقام شركات الديمو ماتتقاطعش مع شركات حقيقية
if (!defined('UPLOADS_DIR')) define('UPLOADS_DIR', DEMO_MODE ? ROOT_DIR . '/uploads/demo/_store' : ROOT_DIR . '/uploads');
define('CONFIG_FILE', ROOT_DIR . '/config.php');

function is_installed(): bool
{
    return is_file(CONFIG_FILE);
}

function app_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = is_installed() ? (require CONFIG_FILE) : [];
        // إعدادات الديمو ممكن تكون في ملف منفصل (config.demo.php، خارج git) بدل ما نلمس config.php بتاع الإنتاج
        if (defined('DEMO_MODE') && DEMO_MODE && !isset($cfg['demo']) && is_file(ROOT_DIR . '/config.demo.php')) { $d = require ROOT_DIR . '/config.demo.php'; if (is_array($d)) $cfg['demo'] = $d; }
        if (defined('DEMO_MODE') && DEMO_MODE) $cfg = demo_config_from($cfg); // الديمو: قاعدة ومفتاح مستقلين، ومفيش أي إعداد من الإنتاج
    }
    return $cfg;
}

function make_pdo(string $host, string $name, string $user, string $pass, int $port = 3306): PDO
{
    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
    return new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = app_config();
        $pdo = make_pdo($c['db_host'], $c['db_name'], $c['db_user'], $c['db_pass'], (int)($c['db_port'] ?? 3306));
    }
    return $pdo;
}

/* ---------- تحديثات قاعدة البيانات ---------- */

function run_migrations(PDO $pdo): array
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS migrations (
        name VARCHAR(100) PRIMARY KEY,
        ran_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $done = $pdo->query("SELECT name FROM migrations")->fetchAll(PDO::FETCH_COLUMN);
    $all = require __DIR__ . '/migrations.php';
    ksort($all, SORT_STRING); // دايمًا بالترتيب (001، 002، …) حتى لو اتكتبوا في الملف بترتيب تاني
    $ran = [];
    foreach ($all as $name => $statements) {
        if (in_array($name, $done, true)) {
            continue;
        }
        foreach ($statements as $sql) {
            if ($sql instanceof Closure) {
                $sql($pdo); // تحديث محتاج كود PHP (زي تشفير البيانات)
            } else {
                try {
                    $pdo->exec($sql);
                } catch (PDOException $e) {
                    // لو تحديث وقف في النص قبل كده: العمود/الفهرس/الجدول موجود خلاص، فنكمّل بدل ما نقف
                    $code = (int)($e->errorInfo[1] ?? 0);
                    if (!in_array($code, [1060, 1061, 1050, 1091], true)) throw $e;
                }
            }
        }
        $st = $pdo->prepare("INSERT INTO migrations (name) VALUES (?)");
        $st->execute([$name]);
        $ran[] = $name;
    }
    return $ran;
}

/**
 * تحديث تلقائي بعد النشر: لما رقم نسخة الكود يختلف عن المخزّن في قاعدة البيانات
 * (يعني اترفعت نسخة جديدة)، نطبّق تحديثات قاعدة البيانات المعلّقة ونحدّث الرقم
 * من غير أي تدخّل يدوي - عشان الموقع يفضل شغّال بعد كل نشر تلقائي.
 * شبكة أمان: لو أي حاجة وقعت، نرجّع false والراوتر يحوّل لصفحة setup.php عشان
 * يتدخّل المدير ويشوف الخطأ، فمفيش حاجة بتتكسر في صمت.
 * قفل GET_LOCK بيضمن إن طلب واحد بس هو اللي يشغّل التحديث والباقي يستنى لحظات.
 */
function app_auto_update(): bool
{
    try {
        $pdo = db();
    } catch (Throwable $e) {
        return false;
    }
    // قفل عشان طلب واحد بس يشغّل التحديث (لو السيرفر مايدعمش GET_LOCK نكمّل بدونه)
    $locked = false;
    try {
        $locked = ((int)$pdo->query("SELECT GET_LOCK('wtd_auto_update', 15)")->fetchColumn() === 1);
    } catch (Throwable $e) { /* بعض الإعدادات بتمنع GET_LOCK؛ نكمّل */ }
    try {
        // اتحدّثت بالفعل بينما كنا بنستنى القفل؟ نقرأ الرقم جديد من القاعدة مباشرة
        try {
            $fresh = $pdo->query("SELECT value FROM settings WHERE name='app_version'")->fetchColumn();
            if ($fresh === APP_VERSION) { $GLOBALS['__settings']['app_version'] = $fresh; return true; }
        } catch (Throwable $e) { /* جدول الإعدادات لسه ما اتعملش؛ المايجريشن هيعمله */ }

        // النسخ القديمة مكانش فيها مفتاح تشفير: نضيفه لـ config.php
        if (empty(app_config()['app_key'])) {
            $GLOBALS['__app_key'] = new_app_key();
            write_config(app_config() + ['app_key' => $GLOBALS['__app_key']]);
        }
        $before = (string)($pdo->query("SELECT value FROM settings WHERE name='app_version'")->fetchColumn() ?: 'غير معروف');
        $ran = run_migrations($pdo);
        save_setting('app_version', APP_VERSION, $pdo);
        try {
            $pdo->prepare("INSERT INTO activity_log (user_id, action, details) VALUES (NULL, 'system.auto_update', ?)")
                ->execute([$before . ' -> ' . APP_VERSION . ($ran ? ' | migrations: ' . count($ran) : '')]);
        } catch (Throwable $e) { /* السجل مش حرج */ }
        return true;
    } catch (Throwable $e) {
        error_log('app_auto_update failed: ' . $e->getMessage());
        return false;
    } finally {
        if ($locked) { try { $pdo->query("SELECT RELEASE_LOCK('wtd_auto_update')"); } catch (Throwable $e) {} }
    }
}

/* ---------- الإعدادات ---------- */

function setting(string $name, $default = null)
{
    // تُقرأ بالاسم لا الجدول كله: القيمة تبقى في الذاكرة طول الطلب، وsave_setting يحدّثها فورًا
    if (!isset($GLOBALS['__settings'])) {
        $GLOBALS['__settings'] = []; $GLOBALS['__set_no'] = $GLOBALS['__set_n'] = [];
        settings_load(array_merge(['site_name', 'app_icon'], settings_known()[0]));
        // الهوية (اسم الموقع + الأيقونة): الإنتاج بيكتبها في ملف مشترك، والديمو بيقراها منه (من غير أي وصول لقاعدة الإنتاج)
        $bf = ROOT_DIR . '/uploads/branding/brand.json';
        if (defined('DEMO_MODE') && DEMO_MODE) {
            $b = is_file($bf) ? json_decode((string)@file_get_contents($bf), true) : null;
            if (is_array($b)) foreach (['site_name', 'app_icon'] as $k) if (isset($b[$k]) && is_string($b[$k])) $GLOBALS['__settings'][$k] = $b[$k];
        } else {
            $j = json_encode(['site_name' => (string)($GLOBALS['__settings']['site_name'] ?? ''), 'app_icon' => (string)($GLOBALS['__settings']['app_icon'] ?? '')], JSON_UNESCAPED_UNICODE);
            if ((is_file($bf) ? (string)@file_get_contents($bf) : '') !== $j) { @mkdir(dirname($bf), 0755, true); @file_put_contents($bf, $j, LOCK_EX); }
        }
    }
    if (array_key_exists($name, $GLOBALS['__settings'])) return $GLOBALS['__settings'][$name];
    if (isset($GLOBALS['__set_no'][$name])) return $default;
    $l = [$name];
    // ثاني اسم للرقم نفسه (شركة أو عضو): تُقرأ معه بقية الأسماء المعروفة لهذا الرقم في استعلام واحد
    if (preg_match('/_(\d{1,9})(?=_|$)/', $name, $m)) { $n = $m[1]; $c = $GLOBALS['__set_n'][$n] = ($GLOBALS['__set_n'][$n] ?? 0) + 1; if ($c === 2) foreach (settings_known()[1] as $k) $l[] = str_replace('#', $n, $k); }
    settings_load($l); settings_known($name);
    return array_key_exists($name, $GLOBALS['__settings']) ? $GLOBALS['__settings'][$name] : $default;
}
/** يقرأ أسماء محددة إلى ذاكرة الطلب، وما لا وجود له يُحفظ أنه غير موجود. استعملها قبل حلقة على شركات كثيرة */
function settings_load(array $names): void
{
    $names = array_values(array_filter(array_unique(array_map('strval', $names)), function ($k) { return !array_key_exists($k, $GLOBALS['__settings'] ?? []) && !isset($GLOBALS['__set_no'][$k]); }));
    foreach (array_chunk($names, 500) as $c) {
        $st = db()->prepare('SELECT name, value FROM settings WHERE name IN (' . rtrim(str_repeat('?,', count($c)), ',') . ')'); $st->execute($c); $got = [];
        foreach ($st->fetchAll() as $r) $got[$r['name']] = $r['value'];
        foreach ($c as $k) if (array_key_exists($k, $got)) $GLOBALS['__settings'][$k] = $got[$k]; else $GLOBALS['__set_no'][$k] = 1;
    }
}
/** الأسماء التي طلبتها الصفحات من قبل: عامة، ومرتبطة برقم (# مكانه). أسماء فقط بلا قيم، وفقدان الملف يزيد الاستعلامات ولا يغيّر نتيجة */
function settings_known(?string $add = null): array
{
    static $k = null, $new = []; $f = UPLOADS_DIR . '/cache/setting_names.json';
    if ($k === null) { $k = json_decode((string)@file_get_contents($f), true); if (!is_array($k) || !is_array($k[0] ?? null) || !is_array($k[1] ?? null) || (int)($k[2] ?? 0) < time() - 7 * 86400) $k = [[], [], time()]; }
    if ($add === null || strlen($add) > 60) return $k;
    $t = preg_replace('/_\d{1,9}(?=_|$)/', '_#', $add, -1, $c); $g = $c ? 1 : 0;
    if ($c > 1 || !preg_match('/^[a-z]+(_([a-z]+\d{0,2}|#))*$/', $t) || count($k[$g]) >= 300 || in_array($t, $k[$g], true)) return $k;
    $k[$g][] = $t;
    if (!$new) register_shutdown_function(function () use (&$new, $f) {
        $o = json_decode((string)@file_get_contents($f), true); if (!is_array($o) || !is_array($o[0] ?? null) || !is_array($o[1] ?? null) || (int)($o[2] ?? 0) < time() - 7 * 86400) $o = [[], [], time()];
        foreach ($new as [$g, $t]) if (count($o[$g]) < 300 && !in_array($t, $o[$g], true)) $o[$g][] = $t;
        if (!is_dir(dirname($f))) @mkdir(dirname($f), 0750, true); $tmp = $f . '.' . getmypid(); if (@file_put_contents($tmp, json_encode($o)) !== false && !@rename($tmp, $f)) @unlink($tmp);
    });
    $new[] = [$g, $t]; return $k;
}

function save_setting(string $name, ?string $value, ?PDO $pdo = null): void
{
    $pdo = $pdo ?: db();
    $st = $pdo->prepare("INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
    $st->execute([$name, $value]);
    if (isset($GLOBALS['__settings'])) $GLOBALS['__settings'][$name] = $value;
}

/** تعديل قيمة JSON في الإعدادات بلا ضياع عند حفظين متزامنين: قفل، ثم قراءة القيمة الحالية من القاعدة، ثم الحفظ */
function setting_json_edit(string $name, callable $fn): array
{
    $pdo = db(); $lk = substr('sj_' . sha1($name), 0, 60);
    try { $q = $pdo->prepare('SELECT GET_LOCK(?, 5)'); $q->execute([$lk]); $q->fetchColumn(); } catch (Throwable $e) {}
    try {
        $st = $pdo->prepare('SELECT value FROM settings WHERE name = ?'); $st->execute([$name]);
        $v = $fn(json_decode((string)$st->fetchColumn(), true) ?: []);
        save_setting($name, json_encode($v, JSON_UNESCAPED_UNICODE));
        return $v;
    } finally { try { $q = $pdo->prepare('SELECT RELEASE_LOCK(?)'); $q->execute([$lk]); $q->fetchColumn(); } catch (Throwable $e) {} }
}
/** ينفّذ دالة بلغة معيّنة (نصوص تصل إلى شخص آخر: بلغة الشركة لا بلغة من ضغط الزر) */
function with_lang(string $l, callable $fn)
{
    $had = array_key_exists('lang', $_COOKIE); $prev = $_COOKIE['lang'] ?? null;
    $_COOKIE['lang'] = $l === 'ar' ? 'ar' : 'en';
    try { return $fn(); } finally { if ($had) $_COOKIE['lang'] = $prev; else unset($_COOKIE['lang']); }
}
/** حجز صفوف المالكين داخل معاملة ثم عدّهم: يمنع مالكَين من تخفيض أحدهما الآخر في اللحظة نفسها */
function owners_lock_count(int $workspaceId): int
{
    $st = db()->prepare("SELECT user_id FROM workspace_users WHERE workspace_id = ? AND role = 'owner' AND status = 'active' FOR UPDATE");
    $st->execute([$workspaceId]);
    return count($st->fetchAll());
}

/* ---------- الجلسة والحماية ---------- */

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    // الجلسة تعيش يوم شغل (8 ساعات من آخر نشاط) بدل الافتراضي (24 دقيقة) اللي كان بيضيّع شغل اللي بيكتب منشور طويل.
    // فولدر خاص برّه الموقع: عشان تنظيف السيرفر الافتراضي (بإعداداته هو) مايمسحهاش بدري
    @ini_set('session.gc_maxlifetime', '28800');
    $sd = rtrim(sys_get_temp_dir(), '/\\') . '/wtd_sess_' . substr(md5(__DIR__), 0, 10);
    if ((is_dir($sd) || @mkdir($sd, 0700, true)) && is_writable($sd)) session_save_path($sd);
    $demo = defined('DEMO_MODE') && DEMO_MODE;
    if ($demo) { $sd2 = $sd . '_demo'; if ((is_dir($sd2) || @mkdir($sd2, 0700, true)) && is_writable($sd2)) session_save_path($sd2); @ini_set('session.gc_maxlifetime', '86400'); }
    session_name($demo ? 'AIPDEMO' : 'ZSESS'); // جلسة الديمو منفصلة تمامًا عن جلسة الحساب الحقيقي
    session_set_cookie_params([
        'lifetime' => $demo ? 86400 : 0,
        'path' => $demo ? '/demo/' : '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (sess_poll_busy()) { http_response_code(200); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); exit('{"ok":false,"busy":true}'); }
    session_start();
}
/** طلب دوري من الخلفية (كل دقيقة أو أقل) والجلسة مشغولة بعملية طويلة: نرد فورًا بدل أن يحجز عملية على الخادم حتى تنتهي المهلة (504). يعيد الطلب نفسه في الجولة التالية */
function sess_poll_busy(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') return false;
    $p = $_GET['p'] ?? ''; if (!isset($_GET['aiping']) && $p !== 'ai_tick' && !($p === 'prospects' && ($_GET['ajax'] ?? '') === 'due')) return false;
    $id = $_COOKIE[session_name()] ?? ''; $sp = session_save_path();
    if (!is_string($id) || !preg_match('/^[A-Za-z0-9,-]{16,256}$/', $id) || $sp === '' || $sp[0] !== '/') return false;
    $h = @fopen($sp . '/sess_' . $id, 'r'); if (!$h) return false;
    $free = flock($h, LOCK_EX | LOCK_NB); if ($free) flock($h, LOCK_UN); fclose($h); return !$free;
}

/**
 * أثناء انتظار خدمة خارجية في صفحة عرض (GET): نحرّر قفل الجلسة حتى لا تنتظر بقية صفحات المستخدم، ثم نستعيدها فورًا فتبقى الكتابة بعدها محفوظة.
 * طلبات الحفظ (POST) تبقى مقفلة، لأن منع الإرسال المكرر يعتمد على القفل.
 */
function sess_pause(): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || headers_sent()) return false;
    session_write_close();
    return true;
}
/** عمل بطيء داخل POST (إرسال إلى المنصة) والجلسة مفتوحة لغيره: لا تتجمد بقية صفحات المستخدم. ما يكتبه $fn في الجلسة لا يُحفظ */
function sess_free(callable $fn)
{
    $on = session_status() === PHP_SESSION_ACTIVE && !headers_sent();
    if ($on) session_write_close();
    try { return $fn(); } finally { sess_resume($on); }
}
function sess_resume(bool $paused): void
{
    if (!$paused || session_status() === PHP_SESSION_ACTIVE || headers_sent()) return;
    // خرج المستخدم أو تغيّر رقم جلسته أثناء الانتظار: لا نعيد إنشاء الجلسة القديمة
    clearstatcache(); $sp = session_save_path(); if ($sp !== '' && $sp[0] === '/' && !is_file($sp . '/sess_' . session_id())) return;
    $old = $_SESSION;
    @session_start();
    // تغيّر الحساب أو الشركة أو المعاينة من تبويب آخر أثناء الانتظار: تكمل الصفحة بهويتها الأولى في الذاكرة ولا تكتب في الجلسة، فلا تختلط شركتان في صفحة واحدة
    foreach (['uid', 'ws', 'impersonator', 'pv', 'admin_enter'] as $k) if (($_SESSION[$k] ?? null) != ($old[$k] ?? null)) { session_abort(); $_SESSION = $old; return; }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** trim لحروف غير لاتينية: trim العادية تعمل بالبايت فتكسر حروفًا عربية تشترك مع « أو · أو ؟ في بايت */
function utrim(?string $s, string $chars): string
{
    $s = (string)$s; $c = '[' . preg_quote($chars, '/') . ']+';
    return preg_replace('/^' . $c . '|' . $c . '$/u', '', $s) ?? trim($s);
}

function check_csrf(): void
{
    // قوائم التحديد الطويلة تصل في حقل واحد (fx-forms.js): حد PHP لعدد الحقول كان يُسقط ما بعد الألف بلا أي رسالة
    if (is_array($_POST['_pack'] ?? null)) { foreach ($_POST['_pack'] as $pk => $pv) { $pv = is_string($pv) ? json_decode($pv, true) : null; if (is_array($pv) && !isset($_POST[$pk])) $_POST[$pk] = array_values(array_filter($pv, 'is_string')); } unset($_POST['_pack']); }
    elseif (($pm = (int)ini_get('max_input_vars')) > 0 && count($_POST, COUNT_RECURSIVE) >= $pm) { // ما بعد الحد لم يصل: لا ننفذ طلبًا ناقصًا
        $msg = t('اخترت عناصر أكثر مما يُستقبل في الطلب الواحد، فلم يُنفَّذ شيء. حدّث الصفحة وقلّل المحدد ثم أعد المحاولة.');
        if (stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json') !== false || !empty($_SERVER['HTTP_X_CSRF_TOKEN'])) { http_response_code(413); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE)); }
        flash('error', $msg); redirect((string)($_SERVER['REQUEST_URI'] ?? url('home')));
    }
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        // طلب أكبر من حد الخادم: PHP يُفرغه كله فيبدو كجلسة منتهية. نقول السبب الحقيقي ونعيد الصفحة نفسها.
        if ($sent === '' && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0 && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_SERVER['HTTP_X_CSRF_TOKEN']) && function_exists('flash') && function_exists('redirect')) {
            $pm = trim((string)ini_get('post_max_size')); flash('error', t('الملفات المرفوعة أكبر من الحد المسموح للطلب الواحد (%s). صغّر الملفات أو ارفعها على دفعات.', $pm !== '' ? $pm : '8M'));
            redirect((string)($_SERVER['REQUEST_URI'] ?? url('home')));
        }
        // صفحات الحساب: تعود الصفحة نفسها بما كُتب عدا كلمة المرور، لا صفحة خطأ مسدودة
        $pg = (string)($GLOBALS['page'] ?? '');
        if (in_array($pg, ['login', 'register', 'forgot'], true) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_SERVER['HTTP_X_CSRF_TOKEN']) && function_exists('auth_page')) {
            $f = function (string $k) { $v = $_POST[$k] ?? ''; return is_string($v) ? mb_substr(trim(preg_replace('/[\p{C}<>]+/u', ' ', $v) ?? ''), 0, 190) : ''; };
            if ($pg === 'register') { $_SESSION['reg_old'] = ['name' => $f('name'), 'email' => $f('email')]; if (preg_match('/^[a-f0-9]{16,128}$/', $f('it'))) $_SESSION['invite_token'] = $f('it'); }
            else $_SESSION['login_email'] = $f('email');
            flash('info', $pg === 'forgot' ? t('انتهت صلاحية الصفحة، فلم يُرسل شيء. أعد المحاولة.') : t('انتهت صلاحية الصفحة. أدخل كلمة المرور مرة أخرى.')); redirect(url($pg));
        }
        http_response_code(419);
        $msg = t('انتهت صلاحية الجلسة (لم يُحفظ شيء). ارجع للصفحة السابقة، وحدّثها، ثم أعد المحاولة - ما كتبته يبقى غالبًا في الصفحة السابقة.');
        if (stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json') !== false || !empty($_SERVER['HTTP_X_CSRF_TOKEN']) || !empty($_SERVER['HTTP_X_WS_ID'])) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => $msg, 'expired' => true], JSON_UNESCAPED_UNICODE)); }
        header('Content-Type: text/html; charset=utf-8');
        exit('<!doctype html><html dir="' . (function_exists('is_rtl') && is_rtl() ? 'rtl' : 'ltr') . '"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>419</title><div style="font-family:system-ui,sans-serif;max-width:520px;margin:12vh auto;padding:28px;border:1px solid #E2F0E9;border-radius:18px;text-align:center"><p style="font-size:2rem;margin:0">⏳</p><h1 style="color:#0F2A1D;font-size:1rem;font-weight:500;line-height:1.7">' . e($msg) . '</h1><button onclick="history.back()" style="background:#07824A;color:#fff;border:0;border-radius:12px;padding:10px 22px;font-size:1rem;cursor:pointer">' . e(t('رجوع')) . '</button></div></html>');
    }
}

function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function client_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    // خلف خادم وسيط يكون العنوان داخليًا وواحدًا لكل الزوار: نأخذ آخر عنوان أضافه الوسيط نفسه. اتصال مباشر من الإنترنت لا تُقرأ ترويسته لأن المرسل يكتبها كما يشاء
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $l = explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']); $x = trim((string)end($l));
        if (filter_var($x, FILTER_VALIDATE_IP)) $ip = $x;
    }
    return substr($ip, 0, 64);
}

/** يمنع تخمين كلمة السر: 5 محاولات فاشلة كل 15 دقيقة لكل IP */
function too_many_attempts(PDO $pdo): bool
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > (NOW() - INTERVAL 15 MINUTE)");
    $st->execute([client_ip()]);
    return (int)$st->fetchColumn() >= 5;
}

function record_failed_attempt(PDO $pdo): void
{
    $pdo->prepare("INSERT INTO login_attempts (ip) VALUES (?)")->execute([client_ip()]);
    $pdo->exec("DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 1 DAY)");
}

function clear_attempts(PDO $pdo): void
{
    // مابنمسحش العداد كله (كان بيتيح تخمين لا نهائي: كذا محاولة غلط ثم دخول بحساب تاني من نفس الـ IP). العداد بيخلص لوحده بعد 15 دقيقة
    $pdo->exec("DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 1 DAY)");
}

/* ---------- المستخدمين ---------- */

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $st = db()->prepare("SELECT * FROM users WHERE id = ?");
            $st->execute([$_SESSION['uid']]);
            $user = $st->fetch() ?: null;
            if (!$user) unset($_SESSION['uid'], $_SESSION['pwfp'], $_SESSION['impersonator'], $_SESSION['imp_pwfp']); // مستخدم اتمسح
            if ($user) {
                // تغيير كلمة السر بيقفل كل الجلسات التانية: بصمة الباسورد في الجلسة لازم تطابق
                $fp = substr(hash('sha256', (string)$user['password_hash']), 0, 16);
                if (!isset($_SESSION['pwfp'])) $_SESSION['pwfp'] = $fp;
                elseif (!hash_equals((string)$_SESSION['pwfp'], $fp) && empty($_SESSION['impersonator'])) { $user = null; unset($_SESSION['uid'], $_SESSION['pwfp']); return null; }
                if (!empty($_SESSION['impersonator']) && isset($_SESSION['imp_pwfp'])) { $ip = db()->prepare('SELECT password_hash, role, status FROM users WHERE id = ?'); $ip->execute([(int)$_SESSION['impersonator']]); $ir = $ip->fetch() ?: []; if (($ir['role'] ?? '') !== 'admin' || ($ir['status'] ?? 'active') !== 'active' || !hash_equals((string)$_SESSION['imp_pwfp'], substr(hash('sha256', (string)($ir['password_hash'] ?? '')), 0, 16))) { $user = null; unset($_SESSION['uid'], $_SESSION['impersonator'], $_SESSION['imp_pwfp'], $_SESSION['pwfp']); return null; } }
                // الدخول بحساب مستخدم ينتهي بعد ساعتين، مثل دخول الدعم إلى شركة
                if (!empty($_SESSION['impersonator'])) { if (empty($_SESSION['imp_at'])) $_SESSION['imp_at'] = time(); if (time() - (int)$_SESSION['imp_at'] > 7200) { $user = null; unset($_SESSION['uid'], $_SESSION['pwfp'], $_SESSION['sk'], $_SESSION['impersonator'], $_SESSION['imp_pwfp'], $_SESSION['imp_sk'], $_SESSION['imp_at']); return null; } }
                // جهاز أنهاه صاحب الحساب من صفحة «حسابي». أثناء الدخول بحساب آخر تُفحص جلسة المدير نفسه. جلسة بلا رمز تمر كما هي
                $imp = !empty($_SESSION['impersonator']); $sk = (string)($_SESSION[$imp ? 'imp_sk' : 'sk'] ?? '');
                if ($sk !== '' && function_exists('sess_alive') && !sess_alive($sk, (int)$_SESSION[$imp ? 'impersonator' : 'uid'])) { $user = null; unset($_SESSION['uid'], $_SESSION['pwfp'], $_SESSION['sk'], $_SESSION['impersonator'], $_SESSION['imp_pwfp'], $_SESSION['imp_sk']); return null; }
                unset($user['password_hash']);
                // حساب موقوف: يخرج فوراً
                if (($user['status'] ?? 'active') !== 'active') {
                    $user = null;
                    unset($_SESSION['uid'], $_SESSION['impersonator'], $_SESSION['pwfp']);
                }
            }
        }
    }
    return $user;
}

function is_admin(): bool
{
    $u = current_user();
    return $u && $u['role'] === 'admin' && !(!empty($_SESSION['pv']) && function_exists('pv_now') && pv_now()); // المعاينة كعضو بلا صلاحيات المنصة
}

function log_activity(string $action, string $details = ''): void
{
    try {
        $u = current_user();
        $w = current_workspace();
        $v = [$u['id'] ?? null, $w['id'] ?? null, $action, mb_substr($details, 0, 2000)]; $by = (int)($_SESSION['impersonator'] ?? 0);
        db()->prepare('INSERT INTO activity_log (user_id, workspace_id, action, details' . ($by ? ', acted_by' : '') . ') VALUES (?, ?, ?, ?' . ($by ? ', ' . $by : '') . ')')->execute($v);
    } catch (Throwable $t) {
        // لا نوقف البرنامج بسبب السجل
    }
}

/* ---------- الشركات (Workspaces) ---------- */

/** الشركات اللي المستخدم عضو فيها (موافق على دعوتها). كل شركة فيها my_role. */
function user_workspaces(bool $fresh = false): array
{
    static $list = null;
    if ($list === null || $fresh) {
        $u = current_user();
        if (!$u) {
            return $list = [];
        }
        // بنرجّع كل شركات المستخدم (حتى الموقوفة/المنتظرة) ما عدا المحذوفة، والبوابة في الراوتر
        // هي اللي بتقرر الوصول الفعلي عبر ws_access_state - عشان المستخدم يشوف صفحة حالة واضحة بدل اختفاء الشركة.
        $st = db()->prepare("SELECT w.*, wu.role AS my_role FROM workspaces w
            JOIN workspace_users wu ON wu.workspace_id = w.id
            WHERE wu.user_id = ? AND wu.status = 'active' AND COALESCE(w.status, 'active') <> 'deleted' ORDER BY w.name");
        $st->execute([$u['id']]);
        $list = $st->fetchAll();
        if (!empty($_SESSION['xl'])) $list = array_values(array_filter($list, function ($w) { return (int)$w['id'] === (int)$_SESSION['xl']['wid']; })); // قادم من نظام خارجي: شركته وحدها
    }
    return $list;
}

/** الشركة المفتوحة دلوقتي. دايماً من ضمن شركات المستخدم، فمستحيل يشوف شركة مش بتاعته. */
function current_workspace(): ?array
{
    // التشغيل الدوري (cron) بيشتغل باسم شركة معينة من غير مستخدم
    if (isset($GLOBALS['__ws_override'])) return $GLOBALS['__ws_override'];
    $list = user_workspaces(); // قد تكون فارغة لمدير منصة ليس عضوًا في أي شركة، ودخوله المؤقت يُفحص بالأسفل
    $id = (int)($_SESSION['ws'] ?? 0);
    if ($id && !empty($_SESSION['admin_enter'][$id]) && time() - (int)$_SESSION['admin_enter'][$id] > 7200) unset($_SESSION['admin_enter'][$id]); // الدخول المؤقت للدعم ساعتان
    foreach ($list as $w) {
        if ((int)$w['id'] === $id) {
            return function_exists('pv_apply') ? pv_apply($w) : $w;
        }
    }
    // دخول مدير المنصة لشركة للدعم: وصول مؤقت من الجلسة، من غير ما يتحوّل لملكية دائمة في قاعدة البيانات
    if ($id && is_admin() && !empty($_SESSION['admin_enter'][$id])) {
        $st = db()->prepare("SELECT * FROM workspaces WHERE id = ? AND COALESCE(status,'active') <> 'deleted'");
        $st->execute([$id]);
        $w = $st->fetch();
        if ($w) { $w['my_role'] = 'owner'; $w['__admin_enter'] = true; return $w; }
        unset($_SESSION['admin_enter'][$id]);
    }
    if (!$list) return null;
    $lw = !$id && ($lu = current_user()) ? (int)setting('last_ws_u' . (int)$lu['id'], '0') : 0; // دخول جديد: آخر شركة اختارها، إن بقي عضوًا فيها
    foreach ($lw ? $list : [] as $w) if ((int)$w['id'] === $lw && ws_access_state($w)['ok']) { $_SESSION['ws'] = $lw; return function_exists('pv_apply') ? pv_apply($w) : $w; }
    $_SESSION['ws'] = (int)$list[0]['id'];
    return $list[0];
}

/**
 * القرار الموثوق لوصول الشركة: الموافقة الإدارية + حالة الاشتراك + الإيقاف.
 * بيرجع ['ok'=>bool, 'reason'=>code, 'label'=>نص]. ده المصدر الوحيد للحقيقة ويتفرض في السيرفر.
 */
function ws_access_state(array $w): array
{
    $status = (string)($w['status'] ?? 'active');
    $approval = (string)($w['approval_status'] ?? 'approved');
    $sub = (string)($w['sub_status'] ?? 'active');
    $override = !empty($w['admin_override']);
    $end = (string)($w['sub_end'] ?? '');
    $mk = function ($reason, $label) { return ['ok' => false, 'reason' => $reason, 'label' => $label]; };

    if ($status === 'deleted') return $mk('deleted', t('الشركة محذوفة.'));
    if ($status === 'suspended') return $mk('suspended', t('الشركة موقوفة من إدارة المنصة.'));
    if ($approval === 'pending_review') return $mk('pending_review', t('طلب شركتك قيد المراجعة من إدارة المنصة.'));
    if ($approval === 'rejected') return $mk('rejected', t('تم رفض طلب هذه الشركة.'));
    if ($approval !== 'approved') return $mk('pending_review', t('طلب شركتك قيد المراجعة.'));

    // الاعتماد الإداري وحده لا يكفي: لازم شروط الاشتراك كمان، إلا باستثناء إداري صريح مسجّل
    if (!$override) {
        if ($end !== '' && $end < date('Y-m-d')) return $mk('expired', t('انتهى اشتراك الشركة. جدّد الاشتراك للمتابعة.'));
        if (in_array($sub, ['canceled', 'expired'], true)) return $mk('expired', t('انتهى اشتراك الشركة. جدّد الاشتراك للمتابعة.'));
        if ($sub === 'pending_payment') return $mk('pending_payment', t('طلب شركتك معتمد - في انتظار تأكيد الدفع لتفعيل الخدمات.'));
        // past_due = مهلة سماح: الوصول متاح مع تنبيه (مش حجب)
    }
    return ['ok' => true, 'reason' => 'active', 'label' => ''];
}

/** شرط SQL لتصفية الشركات المتاح الوصول إليها فعليًا (للـ cron والاستعلامات المجمّعة). */
function ws_access_where(string $a = 'w'): string
{
    return "COALESCE($a.status,'active')='active'"
        . " AND COALESCE($a.approval_status,'approved')='approved'"
        . " AND ($a.admin_override=1 OR ("
        . "COALESCE($a.sub_status,'active') NOT IN ('canceled','expired','pending_payment')"
        . " AND ($a.sub_end IS NULL OR $a.sub_end >= CURDATE())))";
}

/** رقم طلب الشركة المعروض للمستخدم ومالك المنصة. */
function ws_request_no($w): string
{
    $id = is_array($w) ? (int)($w['id'] ?? 0) : (int)$w;
    return 'REQ-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
}

function is_ws_owner(): bool
{
    return ws('my_role') === 'owner';
}

/** الدعوات اللي مستنية رد المستخدم */
function pending_invites(): array
{
    $u = current_user();
    if (!$u) {
        return [];
    }
    $st = db()->prepare("SELECT w.id, w.name, wu.role, inv.name AS invited_by_name FROM workspace_users wu
        JOIN workspaces w ON w.id = wu.workspace_id
        LEFT JOIN users inv ON inv.id = wu.invited_by
        WHERE wu.user_id = ? AND wu.status = 'pending' AND COALESCE(w.status, 'active') <> 'deleted' AND wu.created_at > NOW() - INTERVAL 30 DAY ORDER BY wu.created_at");
    $st->execute([$u['id']]);
    return $st->fetchAll();
}

/** دعوات بالإيميل اتعملت قبل ما الشخص يسجل: تتحول لإشعارات أول ما يعمل حساب */
function claim_email_invites(int $userId, string $email): void
{
    $pdo = db();
    $st = $pdo->prepare("SELECT * FROM workspace_invites WHERE email = ? AND expires_at > NOW()");
    $st->execute([strtolower($email)]);
    foreach ($st->fetchAll() as $inv) {
        $pdo->prepare("INSERT IGNORE INTO workspace_users (workspace_id, user_id, role, status, invited_by) VALUES (?, ?, ?, 'pending', ?)")
            ->execute([$inv['workspace_id'], $userId, $inv['role'], $inv['created_by']]);
    }
    $pdo->prepare("DELETE FROM workspace_invites WHERE email = ?")->execute([strtolower($email)]);
}

function owners_count(int $workspaceId): int
{
    $st = db()->prepare("SELECT COUNT(*) FROM workspace_users WHERE workspace_id = ? AND role = 'owner' AND status = 'active'");
    $st->execute([$workspaceId]);
    return (int)$st->fetchColumn();
}

function role_label(string $r, ?int $wid = null): string // $wid: دور في شركة غير المفتوحة (الأدوار المخصصة تختلف بين الشركات)
{
    $o = function_exists('role_options') ? role_options($wid) : [];
    return $o[$r] ?? ($r === 'owner' ? t('صاحب الشركة') : ($r === 'editor' ? t('محرر') : t('دور محذوف')));
}

function ws(string $field)
{
    $w = current_workspace();
    return $w[$field] ?? null;
}


/* ---------- مساعدات ---------- */

/** عنوان المنصة الموثوق (للروابط اللي بتتبعت بالإيميل): بيتحفظ من طلب مدير منصة مسجّل دخوله */
function site_base(): string { $b = (string)setting('site_base', ''); return $b !== '' ? $b : ''; }
function base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (defined('DEMO_MODE') && DEMO_MODE) $dir = DEMO_BASE;
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

/** الصفحة مفتوحة جوه نافذة منبثقة (popup) */
function is_embed(): bool
{
    return !empty($_GET['embed']);
}

function url(string $page, array $params = []): string
{
    $params = array_merge(['p' => $page], $params);
    if (is_embed() && !isset($params['embed'])) {
        $params['embed'] = 1; // الروابط جوه النافذة المنبثقة تفضل جواها
    }
    return 'index.php?' . http_build_query($params); // الشكل الداخلي ثابت دائمًا، والروابط المختصرة تُطبَّق عند العرض فقط (clean_links)
}

/**
 * الروابط المختصرة: /tenders بدل index.php?p=tenders (مفتاح في إعدادات المنصة).
 * تُطبَّق عند الحدود فقط: روابط الصفحة وشريط العنوان والتحويلات والرسائل. أما url() والبيانات المحفوظة وJSON
 * وعناوين الربط الخارجي (ويب هوك وOAuth وMCP) فتبقى بالشكل الأصلي، وهو يعمل دائمًا سواء كان المفتاح مفتوحًا أو مغلقًا.
 */
function clean_on(): bool
{
    static $on = null; if ($on !== null) return $on;
    if (defined('DEMO_MODE') && DEMO_MODE) return $on = false;
    try { return $on = setting('clean_urls', '0') === '1'; } catch (Throwable $e) { return false; }
}

/** عناوين مسجّلة عند خدمات خارجية أو تستدعيها برامج: لا يتغير شكلها أبدًا */
/** بصمة أيقونة التطبيق: تتغير مع الاسم أو اللغة أو الأيقونة المرفوعة فقط، فلا تُطلب من جديد مع كل إصدار */
function app_icon_v(): string
{
    static $v = null; if ($v !== null) return $v; $f = ROOT_DIR . '/uploads/branding/app-icon.png'; $up = setting('app_icon', '') === '1' && is_file($f);
    return $v = substr(sha1('2|' . (trim((string)setting('site_name', '')) ?: t('لوحة النشر')) . '|' . ($up ? filemtime($f) . filesize($f) : '')), 0, 10);
}
const CLEAN_SKIP = 'mcp|cron|ui_js|appicon|manifest|crm_js|crm_v|[a-z_]*_hook|[a-z_]*oauth[a-z_]*';

/** رابط واحد: نسبي (index.php?p=x) أو مطلق على موقعنا */
function clean_url(string $u): string
{
    if (!clean_on() || strpos($u, 'index.php?p=') === false) return $u;
    $own = array_filter([rtrim((string)setting('site_base', ''), '/'), base_url()]);
    $pre = '/?'; foreach ($own as $o) $pre .= '|' . preg_quote($o . '/', '#');
    return preg_replace_callback('#^(' . $pre . ')index\.php\?p=(?!(?:' . CLEAN_SKIP . ')(?:[&\#]|$))([a-z_]+)(&amp;|&|(?=\#)|$)#', function ($m) { return $m[1] . $m[2] . ($m[3] === '&' || $m[3] === '&amp;' ? '?' : ''); }, $u) ?? $u;
}

/** كل روابط href="..." في صفحة أو رسالة HTML. لا يمس data-href ولا src ولا action ولا JSON */
function clean_links(string $s): string
{
    if (!clean_on() || strpos($s, 'index.php?p=') === false) return $s;
    return preg_replace_callback('#(?<=\shref=")[^"\s<>]*index\.php\?p=[^"<>]*(?=")#', function ($m) { return clean_url($m[0]); }, $s) ?? $s;
}

/**
 * بيانات تتكرر في كل صفحة (أيقونات، نصوص، قائمة الصفحات): ملف باسم بصمة محتواه يحفظه المتصفح سنة بدل إرساله مع كل صفحة.
 * $own مفاتيح تخص المستخدم أو الجلسة: تبقى داخل الصفحة ولا تدخل الملف. وللزائر، أو إن تعذرت الكتابة، يبقى كل شيء داخل الصفحة.
 */
function js_shared(string $name, array $data, array $own = []): string
{
    $f = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG; $mine = array_intersect_key($data, array_flip($own)); $pub = array_diff_key($data, $mine); $js = 'window.' . $name . ' = ' . json_encode($pub ?: new stdClass(), $f) . ';';
    $in = $mine ? '<script>Object.assign(window.' . $name . ', ' . json_encode($mine, $f) . ');</script>' : '';
    if (session_status() !== PHP_SESSION_ACTIVE || !current_user()) return '<script>' . $js . '</script>' . $in;
    $dir = UPLOADS_DIR . '/cache/js'; $h = substr(hash('sha256', $js), 0, 32); $p = $dir . '/' . $h . '.js';
    if (!is_file($p)) {
        if (!is_dir($dir)) @mkdir($dir, 0750, true); $t = $p . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($t, $js) !== strlen($js) || !@rename($t, $p)) { @unlink($t); return '<script>' . $js . '</script>' . $in; }
        foreach ((array)glob($dir . '/*') as $o) if (@filemtime($o) < time() - 30 * 86400) @unlink($o); // نسخ قديمة
    } elseif (@filemtime($p) < time() - 86400) @touch($p);
    return '<script src="index.php?p=ui_js&amp;h=' . $h . '"></script>' . $in;
}
/** يرد قبل فتح الجلسة وقاعدة البيانات: لا ينتظر عملية طويلة، والمحتوى نصوص واجهة لا بيانات */
function js_shared_send(): void
{
    $h = $_GET['h'] ?? ''; $p = UPLOADS_DIR . '/cache/js/' . (is_string($h) ? $h : '') . '.js';
    header('Content-Type: text/javascript; charset=utf-8'); header('X-Content-Type-Options: nosniff');
    if (!is_string($h) || !preg_match('/^[a-f0-9]{32}$/', $h) || !is_file($p)) { http_response_code(404); header('Cache-Control: no-store'); exit; }
    header('Cache-Control: public, max-age=31536000, immutable'); readfile($p); exit;
}

/** الجزء الذي يعمل في المتصفح: عنوان الصفحة، والروابط التي تبنيها السكربتات */
function clean_script(): string
{
    return '<script>window.pgOf=function(u){try{var x=new URL(u==null?location.href:u,location.href);return x.searchParams.get("p")||x.pathname.split("/").pop().split("&")[0].replace(/^index\.php$/,"")||"dashboard"}catch(e){return ""}};'
        . (!clean_on() ? '' : '(function(){var K=/^(' . CLEAN_SKIP . ')$/;function C(u){try{var x=new URL(u,location.href),p=x.searchParams.get("p");if(x.origin!==location.origin||!p||!/^[a-z_]+$/.test(p)||K.test(p)||!/\/(index\.php|[a-z_]+)?$/.test(x.pathname))return u;'
        . 'var q=x.search.slice(1).split("&").filter(function(s){return s&&!/^p=/.test(s)}).join("&");return x.origin+x.pathname.replace(/[^\/]*$/,"")+p+(q?"?"+q:"")+x.hash}catch(e){return u}}window.cleanUrl=C;'
        . '["pushState","replaceState"].forEach(function(n){var f=history[n];history[n]=function(s,t,u){return u==null?f.call(this,s,t):f.call(this,s,t,C(String(u)))}});'
        . 'try{if(/[?&]p=/.test(location.search)&&C(location.href)!==location.href)history.replaceState(history.state,"",location.href)}catch(e){}'
        . 'function L(e){var a=e.target&&e.target.closest&&e.target.closest("a[href*=\"p=\"]");if(!a)return;var h=a.getAttribute("href");if(!/^([^#]*\/)?(index\.php)?\?p=/.test(h))return;var c=C(a.href);if(c!==a.href)a.setAttribute("href",c)}'
        . '["pointerover","focusin","touchstart","mousedown","contextmenu"].forEach(function(n){document.addEventListener(n,L,{capture:true,passive:true})});'
        // الروابط التي تضيفها السكربتات بعد التحميل: تُصحَّح دفعة واحدة بعد كل رسم
        . 'var P=[],W=0;function R(){W=0;var n=P;P=[];n.forEach(function(r){var l=[].slice.call(r.querySelectorAll("a[href*=\"index.php?p=\"]"));if(r.matches("a[href*=\"index.php?p=\"]"))l.push(r);l.forEach(function(a){L({target:a})})})}'
        . 'new MutationObserver(function(m){m.forEach(function(x){x.addedNodes.forEach(function(n){if(n.nodeType===1)P.push(n)})});if(P.length&&!W)W=setTimeout(R,60)}).observe(document.documentElement,{childList:true,subtree:true})})();') . '</script>';
}

/** الصفحات العامة المستقلة عن تصميم المنصة (نموذج، حجز، صفحة هبوط…) */
function clean_page(string $h): string
{
    if (!clean_on() || stripos($h, '<head') === false || strpos($h, 'window.pgOf=') !== false) return $h; // حُقن من قالب الرأس
    return preg_replace('#<head[^>]*>#i', '$0' . str_replace(['\\', '$'], ['\\\\', '\\$'], clean_script()), clean_links($h), 1) ?? $h;
}

function redirect(string $to): void
{
    header('Location: ' . clean_url($to));
    exit;
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flashes(): array
{
    if (!empty($GLOBALS['__keep_flash'])) return [];
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    // منع تكرار نفس الرسالة: لو اتضافت أكتر من مرة في نفس الطلب، أو علقت من طلب سابق (مثلاً انتهاء جلسة أثناء رفع)
    $seen = [];
    $out = [];
    foreach ($f as $x) {
        $k = ($x['type'] ?? '') . '|' . ($x['msg'] ?? '');
        if (isset($seen[$k])) continue;
        $seen[$k] = 1;
        $out[] = $x;
    }
    return $out;
}

function site_timezone(): string
{
    $tz = (string)(ws('timezone') ?: 'Africa/Cairo');
    static $ok = []; if (!isset($ok[$tz])) $ok[$tz] = in_array($tz, timezone_identifiers_list(), true); // تُستدعى مع كل تاريخ
    return $ok[$tz] ? $tz : 'Africa/Cairo';
}

/** يعرض تاريخ من Zernio (UTC) بتوقيت الموقع */
function fmt_date(?string $iso, string $format = 'Y-m-d h:i A'): string
{
    if (!$iso) {
        return '-';
    }
    static $zones = [], $memo = []; // القوائم الطويلة تكرر التواريخ نفسها آلاف المرات
    $zn = site_timezone(); $k = $zn . '|' . $format . '|' . $iso;
    if (isset($memo[$k])) return $memo[$k];
    try {
        $d = new DateTime($iso);
        $d->setTimezone($zones[$zn] ?? ($zones[$zn] = new DateTimeZone($zn)));
        $s = $d->format($format);
        if (count($memo) > 5000) $memo = [];
        return preg_match('/^\d{4}-\d\d-\d\d/', $iso) ? $memo[$k] = $s : $s; // «now» وأمثالها لا تُحفظ
    } catch (Throwable $t) {
        return e($iso);
    }
}

function platform_label(string $p): string
{
    $map = [
        'twitter' => t('X (تويتر)'), 'instagram' => t('انستجرام'), 'facebook' => t('فيسبوك'),
        'linkedin' => t('لينكدإن'), 'tiktok' => t('تيك توك'), 'youtube' => t('يوتيوب'),
        'pinterest' => t('بنترست'), 'reddit' => t('ريديت'), 'bluesky' => t('بلوسكاي'),
        'threads' => t('ثريدز'), 'googlebusiness' => t('جوجل بيزنس'), 'snapchat' => t('سناب شات'),
        'whatsapp' => t('واتساب'), 'telegram' => t('تليجرام'), 'discord' => t('ديسكورد'),
        'slack' => 'Slack', 'metaads' => 'Meta Ads', 'googleads' => 'Google Ads', 'linkedinads' => 'LinkedIn Ads', 'tiktokads' => 'TikTok Ads',
        'xads' => 'X Ads', 'pinterestads' => 'Pinterest Ads', 'redditads' => 'Reddit Ads', 'microsoftads' => 'Microsoft Ads', 'openaiads' => 'OpenAI Ads',
        'shopify' => 'Shopify', 'wordpress' => 'WordPress', 'wix' => 'Wix', 'webflow' => 'Webflow', 'hubspot' => 'HubSpot',
        'googleanalytics' => 'Google Analytics', 'google' => t('جوجل (بريد وتقويم)'), 'microsoft' => t('مايكروسوفت (بريد وتقويم)'),
    ];
    return $map[$p] ?? $p;
}

function status_label(string $s): array
{
    $map = [
        'draft' => [t('مسودة'), 'bg-gray-100 text-gray-700'],
        'pending_approval' => [t('في انتظار الموافقة'), 'bg-amber-100 text-amber-800'],
        'scheduled' => [t('مجدول'), 'bg-blue-100 text-blue-800'],
        'publishing' => [t('جاري النشر'), 'bg-indigo-100 text-indigo-800'],
        'published' => [t('تم النشر'), 'bg-green-100 text-green-800'],
        'failed' => [t('فشل'), 'bg-red-100 text-red-800'],
        'partial' => [t('نُشر جزئياً'), 'bg-orange-100 text-orange-800'],
        'cancelled' => [t('ملغي'), 'bg-gray-100 text-gray-600'],
    ];
    return $map[$s] ?? [$s, 'bg-gray-100 text-gray-700'];
}

/**
 * أيقونات الموقع بنفس ستايل السايد بار (خط رفيع 1.6). بتقبل اسم أو إيموجي قديم (بيتحول لأيقونة مرسومة).
 */
function ui_icon(string $name, string $cls = 'w-5 h-5'): string
{
    static $alias = ['📊' => 'chart', '👥' => 'users', '⏱️' => 'timer', '⏱' => 'timer', '⏳' => 'timer', '🕒' => 'clock', '💬' => 'chat', '📣' => 'megaphone',
        '🔔' => 'bell', '🚀' => 'trend_up', '📉' => 'trend_down', '🔌' => 'plug', '⚡' => 'zap', '🏷️' => 'tag', '🏷' => 'tag', '👍' => 'thumb', '🔎' => 'search', '🔍' => 'search',
        '🏢' => 'building', '📅' => 'calendar', '💡' => 'bulb', '🧩' => 'puzzle', '💰' => 'money', '🎬' => 'film', '🎯' => 'target', '☎' => 'phone', '⚠️' => 'alert', '⚠' => 'alert',
        '✅' => 'check', '❌' => 'x', '👌' => 'check'];
    $p = ui_icon_paths();
    $name = $alias[$name] ?? $name;
    return '<svg class="' . $cls . ' shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="' . ($p[$name] ?? $p['chart']) . '"/></svg>';
}
/** نفس أيقونات القايمة الجانبية (خطوط 1.6). بتتبعت للـ JS كمان عن طريق window.UIC */
function ui_icon_paths(): array
{
    static $p = [
        'fire' => 'M12 21a7 7 0 007-7c0-4-3-6-4-9-1 2-2 3-3 3 0-2-1-4-3-5 0 4-4 6-4 11a7 7 0 007 7zM12 21a3 3 0 003-3c0-2-1.5-3-3-5-1.5 2-3 3-3 5a3 3 0 003 3z',
        'snow' => 'M12 2v20M4.9 6.5l14.2 11M19.1 6.5L4.9 17.5M9 4l3 2 3-2M9 20l3-2 3 2',
        'trophy' => 'M8 4h8v5a4 4 0 01-8 0zM8 6H5a3 3 0 003 4M16 6h3a3 3 0 01-3 4M12 13v4M8 21h8M9 17h6',
        'play' => 'M7 4l13 8-13 8z',
        'gear' => 'M12 15a3 3 0 100-6 3 3 0 000 6zM19 12a7 7 0 00-.1-1.2l2-1.5-2-3.4-2.3.9a7 7 0 00-2-1.2L14 3h-4l-.6 2.6a7 7 0 00-2 1.2l-2.3-.9-2 3.4 2 1.5A7 7 0 005 12c0 .4 0 .8.1 1.2l-2 1.5 2 3.4 2.3-.9a7 7 0 002 1.2L10 21h4l.6-2.6a7 7 0 002-1.2l2.3.9 2-3.4-2-1.5c.1-.4.1-.8.1-1.2z',
        'plus' => 'M12 5v14M5 12h14',
        'user' => 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21a8 8 0 0116 0',
        'user_plus' => 'M10 12a4 4 0 100-8 4 4 0 000 8zM2 21a8 8 0 0113-6.3M19 14v6M16 17h6',
        'inbox' => 'M3 13l3-8h12l3 8v6H3zM3 13h5l1 3h6l1-3h5',
        'mail' => 'M3 6h18v12H3zM3 7l9 7 9-7',
        'star' => 'M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z',
        'file' => 'M6 3h9l4 4v14H6zM14 3v5h5M9 13h6M9 17h6',
        'list' => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
        'grid' => 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
        'kanban' => 'M4 4h4v16H4zM10 4h4v10h-4zM16 4h4v7h-4z',
        'filter' => 'M3 5h18l-7 8v6l-4 2v-8z',
        'sort' => 'M7 4v16M3 8l4-4 4 4M17 20V4M13 16l4 4 4-4',
        'refresh' => 'M20 11a8 8 0 00-14.9-4M4 4v4h4M4 13a8 8 0 0014.9 4M20 20v-4h-4',
        'link' => 'M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1',
        'mic' => 'M12 3a3 3 0 00-3 3v6a3 3 0 006 0V6a3 3 0 00-3-3zM5 11a7 7 0 0014 0M12 18v3',
        'download' => 'M12 4v12M7 11l5 5 5-5M4 20h16',
        'upload' => 'M12 20V8M7 13l5-5 5 5M4 4h16',
        'magnet' => 'M6 3v8a6 6 0 0012 0V3h-4v8a2 2 0 01-4 0V3zM6 7h4M14 7h4',
        'pin' => 'M12 21s-7-6.2-7-12a7 7 0 0114 0c0 5.8-7 12-7 12zM12 11a2 2 0 100-4 2 2 0 000 4z',
        'route' => 'M6 19a2 2 0 100-4 2 2 0 000 4zM18 9a2 2 0 100-4 2 2 0 000 4zM6 15V9a4 4 0 014-4h6M18 9v6a4 4 0 01-4 4H8',
        'eye' => 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 15a3 3 0 100-6 3 3 0 000 6z',
        'click' => 'M9 9l11 4-5 2-2 5zM4 4l2.5 2.5M9 2v3M2 9h3',
        'heart' => 'M12 20s-8-5-8-11a4.5 4.5 0 018-2.8A4.5 4.5 0 0120 9c0 6-8 11-8 11z',
        'hash' => 'M5 9h15M4 15h15M10 3L8 21M16 3l-2 18',
        'flask' => 'M9 3h6M10 3v6L4 19a1 1 0 001 2h14a1 1 0 001-2l-6-10V3M7 15h10',
        'layers' => 'M12 3l9 5-9 5-9-5zM3 13l9 5 9-5M3 17l9 5 9-5',
        'chevron' => 'M9 6l6 6-6 6',
        'dots' => 'M12 6h.01M12 12h.01M12 18h.01',
        'wallet' => 'M3 7a2 2 0 012-2h13v4M3 7v10a2 2 0 002 2h15v-5M3 7h17v5h-4a2.5 2.5 0 000 5h4',
        'new' => 'M12 3l1.5 3.5L17 8l-3.5 1.5L12 13l-1.5-3.5L7 8l3.5-1.5zM5 15l.8 2.2L8 18l-2.2.8L5 21l-.8-2.2L2 18l2.2-.8zM19 13l.7 1.8 1.8.7-1.8.7L19 18l-.7-1.8-1.8-.7 1.8-.7z',
        'cloud' => 'M7 18h10.500a4 4 0 00.600-7.950A6 6 0 006.600 9.200 4.500 4.500 0 007 18z',
        'folder' => 'M3 6a1 1 0 011-1h5l2 2h9a1 1 0 011 1v10a1 1 0 01-1 1H4a1 1 0 01-1-1z',
        'image' => 'M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5M15 9.5h.01',
        'camera' => 'M4 8h3l2-3h6l2 3h3v11H4zM12 17a4 4 0 100-8 4 4 0 000 8z',
        'key' => 'M14 10a4 4 0 11-1.2-2.8L21 15v3h-3v-2h-2v-2h-2l-1.2-1.2A4 4 0 0114 10zM8.5 9.5h.01',
        'sun' => 'M12 17a5 5 0 100-10 5 5 0 000 10zM12 1v2M12 21v2M4.2 4.2l1.4 1.4M18.4 18.4l1.4 1.4M1 12h2M21 12h2M4.2 19.8l1.4-1.4M18.4 5.6l1.4-1.4',
        'scissors' => 'M6 9a3 3 0 100-6 3 3 0 000 6zM6 21a3 3 0 100-6 3 3 0 000 6zM20 4L8.1 15.9M14.5 14.5L20 20M8.1 8.1L12 12',
        'chevron-right' => 'M9 6l6 6-6 6', 'chevron-down' => 'M6 9l6 6 6-6', 'percent' => 'M19 5L5 19M7.5 9a1.5 1.5 0 100-3 1.5 1.5 0 000 3zM16.5 18a1.5 1.5 0 100-3 1.5 1.5 0 000 3z', 'coins' => 'M9 14c3.3 0 6-1.3 6-3s-2.7-3-6-3-6 1.3-6 3 2.7 3 6 3zM3 11v4c0 1.7 2.7 3 6 3s6-1.3 6-3v-4M15 9.5c3.1.2 6-1 6-2.5 0-1.7-2.7-3-6-3-2 0-3.7.5-4.8 1.2M21 7v4c0 1.4-1.9 2.6-4.5 2.9', 'globe' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM3 12h18M12 3a14 14 0 010 18M12 3a14 14 0 000 18', 'chevron-left' => 'M15 6l-6 6 6 6',
        'undo' => 'M9 14L4 9l5-5M4 9h10a6 6 0 010 12h-3', 'redo' => 'M15 14l5-5-5-5M20 9H10a6 6 0 000 12h3', 'type' => 'M5 6V4h14v2M12 4v16M9 20h6',
        'shapes' => 'M4 4h7v7H4zM17.5 4a3.5 3.5 0 110 7 3.5 3.5 0 010-7zM12 20l4-7 4 7z', 'pointer' => 'M5 3l14 8-6 2-2 6z', 'up' => 'M12 19V5M5 12l7-7 7 7', 'down' => 'M12 5v14M5 12l7 7 7-7',
        'lock' => 'M6 11h12v10H6zM8 11V7a4 4 0 018 0v4',
        'palette' => 'M12 21a9 9 0 110-18c5 0 9 3.6 9 8 0 2.5-2 4-4.5 4H15a2 2 0 00-1.4 3.4A1.5 1.5 0 0112 21zM7.5 11h.01M10 7.5h.01M14.5 7.5h.01M17 11h.01',
        'sliders' => 'M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0M16 4v4M8 10v4M16 16v4',
        'id' => 'M3 5h18v14H3zM8 12a2 2 0 100-4 2 2 0 000 4zM5 16a3 3 0 016 0M14 9h4M14 13h4',
        'pencil' => 'M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4',
        'trash' => 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6',
        'copy' => 'M8 8h11v12H8zM5 16V4h11',
        'pause' => 'M8 5v14M16 5v14',
        'ban' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM5.6 5.6l12.8 12.8',
        'share' => 'M14 5h5v5M19 5l-8 8M18 14v5H5V6h5',
        'chart' => 'M4 20V10M10 20V4M16 20v-8M21 20H3',
        'users' => 'M9 11a4 4 0 100-8 4 4 0 000 8zM2 21v-1a6 6 0 0112 0v1M16 3.5a4 4 0 010 7.5M22 21v-1a6 6 0 00-4-5.6',
        'timer' => 'M12 21a8 8 0 100-16 8 8 0 000 16zM12 9v4l2 2M10 2h4M12 2v3',
        'clock' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2',
        'chat' => 'M4 5h16v11H9l-5 4z',
        'megaphone' => 'M3 11v2a1 1 0 001 1h2l5 4V6L6 10H4a1 1 0 00-1 1zM15 8a5 5 0 010 8M18 5a9 9 0 010 14',
        'bell' => 'M6 16V11a6 6 0 1112 0v5l2 2H4zM10 21h4',
        'trend_up' => 'M3 17l6-6 4 4 8-8M15 7h6v6',
        'trend_down' => 'M3 7l6 6 4-4 8 8M15 17h6v-6',
        'plug' => 'M9 3v5M15 3v5M6 8h12v3a6 6 0 01-12 0zM12 17v4',
        'zap' => 'M13 2L4 14h7l-1 8 9-12h-7z',
        'tag' => 'M3 12V4h8l10 10-8 8zM7.5 8.5h.01',
        'thumb' => 'M7 10v11H4V10zM7 10l4-7a2 2 0 012 2v4h6a2 2 0 012 2.3l-1.2 7A2 2 0 0117.8 21H7',
        'search' => 'M11 18a7 7 0 100-14 7 7 0 000 14zM20 20l-4-4',
        'building' => 'M4 21V5a1 1 0 011-1h9a1 1 0 011 1v16M15 9h4a1 1 0 011 1v11M3 21h18M8 8h3M8 12h3M8 16h3',
        'calendar' => 'M4 6a1 1 0 011-1h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1zM4 10h16M8 3v4M16 3v4',
        'bulb' => 'M9 18h6M10 21h4M12 3a6 6 0 00-4 10.5c.7.7 1 1.5 1 2.5h6c0-1 .3-1.8 1-2.5A6 6 0 0012 3z',
        'puzzle' => 'M4 4h6v6H4zM14 14h6v6h-6zM10 7h4a3 3 0 013 3v4M7 10v4a3 3 0 003 3h4',
        'money' => 'M3 7a2 2 0 012-2h13v4M3 7v10a2 2 0 002 2h15v-5M3 7h17v5h-4a2.5 2.5 0 000 5h4',
        'film' => 'M4 5h16v14H4zM8 5v14M16 5v14M4 9h4M4 15h4M16 9h4M16 15h4',
        'target' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 17a5 5 0 100-10 5 5 0 000 10zM12 13a1 1 0 100-2 1 1 0 000 2z',
        'phone' => 'M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a1 1 0 01-1 1A16 16 0 014 5a1 1 0 011-1z',
        'alert' => 'M12 4l9 16H3zM12 10v4M12 17.5v.01',
        'check' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM8 12l3 3 5-6',
        'x' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM9 9l6 6M15 9l-6 6',
        'spark' => 'M12 3l1.9 4.6L18.5 9l-4.6 1.9L12 15.5l-1.9-4.6L5.5 9l4.6-1.4zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z',
    ];
    return $p;
}

/** خلايا CSV: اللي بيبدأ بـ = + - @ يتقري كنص مش معادلة في إكسل */
function csv_safe(array $row): array
{
    return array_map(function ($v) { if (!is_string($v) || $v === '' || is_numeric($v)) return $v; return strpos("=+-@\t\r", $v[0]) !== false ? "'" . $v : $v; }, $row);
}

/** رقم نسخة الملف حسب وقت تعديله، حتى يحمّل المتصفح النسخة الجديدة بعد أي تعديل */
function asset_v(string $p): string
{
    $f = dirname(__DIR__) . '/' . ltrim($p, '/');
    return (string)(@filemtime($f) ?: APP_VERSION);
}
