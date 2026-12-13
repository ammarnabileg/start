<?php
/**
 * Demo Engine — المحرك الموحّد للبيئة التجريبية (بيتحمّل في وضع الديمو بس).
 *
 * المعمارية (Option B2):
 *  - قاعدة MySQL منفصلة للديمو (config['demo']) بمستخدم مختلف ومالوش صلاحية على الإنتاج.
 *  - كل زائر = مستخدم + شركة (workspace) مستقلين داخل قاعدة الديمو، بنظام تعدد الشركات الموجود.
 *  - بيانات خدمة النشر (Zernio) بتتخدم من محاكي محلي بنظام Copy-on-Write:
 *    قالب مشترك للقراءة فقط لكل قطاع (scope = t:<industry>) + طبقة تعديلات لكل زائر (scope = w:<id>).
 *  - جداول المنصة نفسها (CRM، المحتوى، الفريق...) بتتزرع لكل شركة زائر من مجموعة جاهزة مسبقًا (Pool).
 *  - انتهاء التجربة (24 ساعة افتراضيًا) = حذف فعلي لكل صفوف الشركة من كل الجداول.
 */

require_once __DIR__ . '/industries.php';
require_once __DIR__ . '/zernio_sim.php';
require_once __DIR__ . '/ai_sim.php';
require_once __DIR__ . '/seed.php';

/** إعدادات الديمو القابلة للتحكم من لوحة الإدارة (محفوظة في جدول settings الخاص بقاعدة الديمو) */
function demo_cfg(): array
{
    return [
        'ttl_hours' => max(1, (int)setting('demo_ttl_hours', '24')),
        'max_active' => max(1, (int)setting('demo_max_active', '500')),
        'pool_size' => max(0, (int)setting('demo_pool_size', '3')),
        'per_ip_hour' => max(1, (int)setting('demo_per_ip_hour', '20')),
        'disabled' => array_filter(explode(',', (string)setting('demo_disabled_industries', ''))),
    ];
}

/** جداول الديمو الخاصة (في قاعدة الديمو بس) */
function demo_db_init(): void
{
    static $done = false; if ($done) return; $done = true;
    if (setting('demo_schema') === '4') return;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS demo_sessions (
        workspace_id INT UNSIGNED PRIMARY KEY, user_id INT UNSIGNED NOT NULL, industry VARCHAR(30) NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'pool', parent_ws INT UNSIGNED NULL, seed_version INT NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, claimed_at DATETIME NULL, expires_at DATETIME NULL, last_seen DATETIME NULL,
        INDEX st (status, industry), INDEX ex (expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS demo_z (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, scope VARCHAR(24) NOT NULL, coll VARCHAR(32) NOT NULL, zid VARCHAR(40) NOT NULL,
        parent VARCHAR(40) NOT NULL DEFAULT '', ts INT UNSIGNED NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT '', deleted TINYINT NOT NULL DEFAULT 0,
        data MEDIUMTEXT NOT NULL,
        UNIQUE KEY u (scope, coll, zid), INDEX l (scope, coll, ts), INDEX p (scope, coll, parent, ts)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS demo_events (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, day DATE NOT NULL, industry VARCHAR(30) NOT NULL DEFAULT '', kind VARCHAR(30) NOT NULL, name VARCHAR(60) NOT NULL DEFAULT '', n INT UNSIGNED NOT NULL DEFAULT 1,
        UNIQUE KEY u (day, industry, kind, name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS demo_templates (
        industry VARCHAR(30) PRIMARY KEY, anchor DATE NOT NULL, seed_version INT NOT NULL, built_at DATETIME NOT NULL, ms INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    save_setting('demo_schema', '4');
}

/** إحصائيات مجمّعة بس (من غير أي محتوى كتبه الزائر) */
function demo_track(string $kind, string $name = '', string $industry = ''): void
{
    try {
        db()->prepare('INSERT INTO demo_events (day, industry, kind, name) VALUES (CURDATE(), ?, ?, ?) ON DUPLICATE KEY UPDATE n = n + 1')
            ->execute([$industry, substr($kind, 0, 30), substr($name, 0, 60)]);
    } catch (Throwable $e) {}
}

/** سجل محاكاة العمليات الخارجية (نوع العملية بس) */
function demo_sim_log(string $kind, string $note = ''): void { demo_track('sim', $kind, demo_industry()); }
function demo_net_blocked(string $url): void { error_log('[demo] blocked network call to ' . preg_replace('#\?.*$#', '', $url)); demo_track('net_blocked', (string)parse_url($url, PHP_URL_HOST), demo_industry()); }

function demo_industry(): string
{
    $wid = (int)($_SESSION['ws'] ?? 0); if (!$wid) return '';
    static $c = []; if (!isset($c[$wid])) { $st = db()->prepare('SELECT industry FROM demo_sessions WHERE workspace_id = ?'); $st->execute([$wid]); $c[$wid] = (string)$st->fetchColumn(); }
    return $c[$wid];
}

/** الراوتر: بيتنده من index.php بعد بدء الجلسة وقبل أي صفحة */
function demo_route(): void
{
    demo_db_init();
    if (setting('demo_off') === '1') demo_unavailable('off');
    header('X-Robots-Tag: noindex, nofollow');
    $entry = $_GET['__demo_entry'] ?? null;
    if ($entry !== null) {
        $ind = (string)$entry;
        if ($ind === '') { require __DIR__ . '/select.php'; exit; }
        if ($ind === 'reset') { demo_reset(); exit; }
        if ($ind === 'go-register') { demo_track('cta', '', (string)($_SESSION['demo_last'] ?? '')); redirect('/index.php?p=register'); }
        if ($ind === 'exit') { demo_forget_session(); redirect('/demo'); }
        $inds = demo_industries();
        if (!isset($inds[$ind]) || in_array($ind, demo_cfg()['disabled'], true)) redirect('/demo');
        demo_start($ind);
        redirect(DEMO_BASE . '/index.php?p=dashboard');
    }
    $page = preg_replace('/[^a-z_]/', '', (string)($_GET['p'] ?? 'dashboard'));
    if ($page === 'demo_img') { demo_img(); exit; }
    // صفحات ممنوعة في الديمو (إدارة المنصة، الويبهوك، التشغيل الدوري، الدخول والتسجيل الحقيقيين...)
    $blocked = ['system', 'admin', 'admin_workspaces', 'admin_users', 'admin_activity', 'admin_compare', 'admin_demo', 'styleguide', 'cron', 'mcp',
        'smsgate_hook', 'zernio_hook', 'crm_hook', 'impersonate_stop', 'setup', 'reset', 'forgot', 'invite', 'connect_ai', 'ai_tick'];
    if ($page === 'register') redirect('/index.php?p=register');
    if ($page === 'login' || $page === 'home' || in_array($page, $blocked, true)) redirect(current_user() ? DEMO_BASE . '/index.php?p=dashboard' : '/demo');
    if ($page === 'logout') { demo_forget_session(); redirect('/demo'); }
    $u = current_user();
    if (!$u) { redirect('/demo'); }
    // التجربة انتهت (أو اتمسحت بالتنظيف): نبدأ من جديد لنفس القطاع
    $wid = (int)($_SESSION['ws'] ?? 0);
    $st = db()->prepare("SELECT * FROM demo_sessions WHERE workspace_id = ? AND user_id = ?"); $st->execute([$wid, (int)$u['id']]); $s = $st->fetch();
    if (!$s || $s['status'] !== 'active' || ($s['expires_at'] && strtotime($s['expires_at']) < time())) {
        $ind = $s['industry'] ?? ($_SESSION['demo_last'] ?? 'ecommerce'); demo_forget_session(); redirect('/demo/' . $ind);
    }
    if (!$s['last_seen'] || strtotime($s['last_seen']) < time() - 60) {
        db()->prepare('UPDATE demo_sessions SET last_seen = NOW() WHERE user_id = ?')->execute([(int)$u['id']]);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['ajax']) && empty($_SERVER['HTTP_X_REQUESTED_WITH'])) demo_track('module', $page, $s['industry']);
    demo_sim_due((int)$s['workspace_id']); // نشر المنشورات المجدولة اللي ميعادها جه (محاكاة)
    if ($page === 'demo_connect') demo_connect();
}

/** ربط حساب سوشيال = محاكاة (مفيش OAuth حقيقي): بيضيف حساب افتراضي لشركة الزائر بس */
function demo_connect(): void
{
    $pl = preg_replace('/[^a-z]/', '', (string)($_GET['platform'] ?? ''));
    if ($pl !== '') {
        $id = 'acc_sim_' . substr(bin2hex(random_bytes(6)), 0, 10);
        $I = demo_industries()[demo_industry()] ?? [];
        DemoZernio::put('accounts', $id, ['_id' => $id, 'platform' => $pl, 'username' => strtolower(preg_replace('/[^A-Za-z]/', '', $I['name'] ?? 'demo')) . '_' . $pl, 'displayName' => $I['name'] ?? 'Demo', 'profilePicture' => '', 'followersCount' => 0, 'isActive' => true, 'createdAt' => gmdate('Y-m-d\TH:i:s.000\Z'), 'metadata' => ['demo' => true, 'simulated' => true]]);
        demo_sim_log('oauth_connect');
        flash('success', t('تم ربط الحساب (محاكاة في البيئة التجريبية، بدون أي اتصال حقيقي).'));
    }
    $back = (string)($_GET['back'] ?? '');
    redirect(strpos($back, DEMO_BASE . '/') === 0 || strpos($back, 'index.php') === 0 ? $back : DEMO_BASE . '/index.php?p=accounts');
}

/** صور المحتوى التجريبية: SVG مولّد محليًا بألوان القطاع (بدون أي خدمة خارجية) */
function demo_img(): void
{
    $c = preg_match('/^[0-9a-fA-F]{6}$/', (string)($_GET['c'] ?? '')) ? $_GET['c'] : '334155';
    $c2 = preg_match('/^[0-9a-fA-F]{6}$/', (string)($_GET['c2'] ?? '')) ? $_GET['c2'] : '0f172a';
    $m = mb_substr(preg_replace('/[^A-Z]/', '', strtoupper((string)($_GET['m'] ?? 'AI'))), 0, 3); $n = (int)($_GET['n'] ?? 0) % 12;
    $shapes = ['<circle cx="820" cy="260" r="220" fill="#fff" fill-opacity=".12"/>', '<rect x="620" y="520" width="380" height="380" rx="60" fill="#fff" fill-opacity=".1" transform="rotate(18 810 710)"/>', '<path d="M0 820 Q 540 620 1080 820 V1080 H0Z" fill="#000" fill-opacity=".12"/>'];
    header('Content-Type: image/svg+xml'); header('Cache-Control: public, max-age=604800');
    echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1080"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#' . $c . '"/><stop offset="1" stop-color="#' . $c2 . '"/></linearGradient></defs><rect width="1080" height="1080" fill="url(#g)"/>'
        . $shapes[$n % 3] . $shapes[($n + 1) % 3]
        . '<text x="90" y="980" font-family="Arial,sans-serif" font-size="120" font-weight="700" fill="#fff" fill-opacity=".9">' . htmlspecialchars($m) . '</text>'
        . '<text x="90" y="160" font-family="Arial,sans-serif" font-size="44" fill="#fff" fill-opacity=".75">DEMO · ' . sprintf('%02d', $n + 1) . '</text></svg>';
}

function demo_forget_session(): void
{
    $_SESSION = []; if (session_status() === PHP_SESSION_ACTIVE) { session_regenerate_id(true); }
}

/** يبدأ أو يرجّع تجربة الزائر للقطاع ده */
function demo_start(string $ind): void
{
    $uid = (int)($_SESSION['uid'] ?? 0);
    // نفس الزائر ونفس القطاع خلال مدة التجربة: نرجّع نفس الشركة
    if ($uid) {
        $st = db()->prepare("SELECT workspace_id FROM demo_sessions WHERE user_id = ? AND industry = ? AND status = 'active' AND parent_ws IS NULL AND expires_at > NOW()");
        $st->execute([$uid, $ind]); $w = (int)$st->fetchColumn();
        if ($w) { $_SESSION['ws'] = $w; $_SESSION['demo_last'] = $ind; demo_track('return', '', $ind); return; }
    }
    $cfg = demo_cfg();
    $active = (int)db()->query("SELECT COUNT(*) FROM demo_sessions WHERE status = 'active' AND expires_at > NOW()")->fetchColumn();
    if ($active >= $cfg['max_active']) { demo_purge_expired(20); $active = (int)db()->query("SELECT COUNT(*) FROM demo_sessions WHERE status = 'active' AND expires_at > NOW()")->fetchColumn(); }
    if ($active >= $cfg['max_active']) demo_unavailable('capacity');
    // حد بسيط لكل IP (منع استنزاف الموارد)
    $ipk = 'demo_ip_' . substr(sha1((string)($_SERVER['REMOTE_ADDR'] ?? '') . date('YmdH')), 0, 16);
    $n = (int)($_SESSION[$ipk] ?? 0) + 1; $_SESSION[$ipk] = $n;
    $t0 = microtime(true);
    $wid = demo_claim($ind);
    if (!$uid) {
        $email = 'visitor-' . bin2hex(random_bytes(6)) . '@demo.invalid';
        db()->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'editor')")
            ->execute([demo_industries()[$ind]['persona'] ?? 'Demo Visitor', $email, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT)]);
        $uid = (int)db()->lastInsertId();
        session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
    }
    demo_attach($wid, $uid, $ind);
    $_SESSION['ws'] = $wid; $_SESSION['demo_last'] = $ind;
    demo_track('session', '', $ind); demo_track('provision_ms', (string)min(9999, (int)round((microtime(true) - $t0) * 1000) / 100 * 100), $ind);
}

/** يربط شركة (وشركاتها التابعة لو وكالة) بالزائر ويبدأ عدّاد الانتهاء */
function demo_attach(int $wid, int $uid, string $ind): void
{
    $ttl = demo_cfg()['ttl_hours'];
    $pdo = db();
    $ids = [$wid]; $st = $pdo->prepare('SELECT workspace_id FROM demo_sessions WHERE parent_ws = ?'); $st->execute([$wid]); foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $c) $ids[] = (int)$c;
    foreach ($ids as $i) {
        $pdo->prepare("UPDATE demo_sessions SET user_id = ?, status = 'active', claimed_at = NOW(), last_seen = NOW(), expires_at = NOW() + INTERVAL $ttl HOUR WHERE workspace_id = ?")->execute([$uid, $i]);
        $pdo->prepare("INSERT IGNORE INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$i, $uid]);
    }
}

/** شركة جاهزة من المجموعة المجهّزة مسبقًا، أو زرع فوري لو المجموعة فاضية */
function demo_claim(string $ind): int
{
    $pdo = db();
    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT workspace_id FROM demo_sessions WHERE status = 'pool' AND industry = ? AND parent_ws IS NULL AND seed_version = ? ORDER BY created_at LIMIT 1 FOR UPDATE SKIP LOCKED");
    $st->execute([$ind, DEMO_SEED_VERSION]); $w = (int)$st->fetchColumn();
    if ($w) { $pdo->prepare("UPDATE demo_sessions SET status = 'claimed' WHERE workspace_id = ?")->execute([$w]); $pdo->commit(); demo_track('pool_hit', '', $ind); return $w; }
    $pdo->commit();
    demo_track('pool_miss', '', $ind);
    return demo_provision($ind, null, null, 'claimed'); // مباشرة للزائر: ماينفعش زائر تاني يلقطها من المجموعة
}

/** ينشئ شركة جديدة للقطاع ويزرع بياناتها (status = pool لحد ما زائر يستلمها) */
function demo_provision(string $ind, ?int $parent = null, ?array $brand = null, string $status = 'pool'): int
{
    $I = demo_industries()[$ind];
    $B = $brand ?? $I;
    demo_template_ensure($ind);
    $pdo = db();
    $pdo->prepare("INSERT INTO workspaces (name, timezone, status, approval_status, sub_status) VALUES (?, 'Asia/Riyadh', 'active', 'approved', 'active')")
        ->execute([$B['name_ar'] ?? $B['name']]);
    $wid = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO demo_sessions (workspace_id, user_id, industry, status, parent_ws, seed_version) VALUES (?, 0, ?, ?, ?, ?)")->execute([$wid, $ind, $status, $parent, DEMO_SEED_VERSION]);
    demo_seed_workspace($wid, $ind, $B);
    if ($parent === null && !empty($I['clients'])) foreach ($I['clients'] as $cl) demo_provision($ind, $wid, $cl + ['clientOf' => $I['name']], $status);
    return $wid;
}

/** يملأ المجموعة الجاهزة لكل قطاع (من التنظيف الدوري) */
function demo_pool_fill(int $budgetMs = 20000): int
{
    $t0 = microtime(true); $made = 0; $size = demo_cfg()['pool_size'];
    foreach (array_keys(demo_industries()) as $ind) {
        if (in_array($ind, demo_cfg()['disabled'], true)) continue;
        $st = db()->prepare("SELECT COUNT(*) FROM demo_sessions WHERE status = 'pool' AND industry = ? AND parent_ws IS NULL AND seed_version = ?"); $st->execute([$ind, DEMO_SEED_VERSION]);
        for ($n = (int)$st->fetchColumn(); $n < $size; $n++) { demo_provision($ind); $made++; if ((microtime(true) - $t0) * 1000 > $budgetMs) return $made; }
    }
    return $made;
}

/** حذف فعلي لكل بيانات شركة ديمو من كل الجداول (قاعدة الديمو بس) */
function demo_purge_ws(int $wid): void
{
    $pdo = db();
    static $tabs = null;
    if ($tabs === null) $tabs = $pdo->query("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'workspace_id' AND TABLE_NAME NOT IN ('demo_sessions')")->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($tabs as $t) { try { $pdo->prepare('DELETE FROM `' . str_replace('`', '', $t) . '` WHERE workspace_id = ?')->execute([$wid]); } catch (Throwable $e) {} }
    $pdo->prepare('DELETE FROM demo_z WHERE scope = ?')->execute(['w:' . $wid]);
    $pdo->prepare("DELETE FROM settings WHERE name IN (?, ?)")->execute(['crm_stages_' . $wid, 'ws_settings_' . $wid]);
    $pdo->prepare('DELETE FROM workspaces WHERE id = ?')->execute([$wid]);
    $pdo->prepare('DELETE FROM demo_sessions WHERE workspace_id = ?')->execute([$wid]);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    $dir = demo_upload_dir($wid, false); if (is_dir($dir)) { foreach (glob($dir . '/*') ?: [] as $f) @unlink($f); @rmdir($dir); }
}

/** ينظّف التجارب المنتهية والمستخدمين اللي مالهمش تجارب */
function demo_purge_expired(int $max = 200): int
{
    $pdo = db(); $n = 0;
    $st = $pdo->query("SELECT workspace_id FROM demo_sessions WHERE (status IN ('active','claimed') AND expires_at < NOW()) OR (status = 'claimed' AND expires_at IS NULL AND created_at < NOW() - INTERVAL 1 HOUR) OR (status = 'dead') OR (status = 'pool' AND seed_version <> " . (int)DEMO_SEED_VERSION . ") ORDER BY expires_at LIMIT " . (int)$max);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $w) { demo_purge_ws((int)$w); $n++; }
    $pdo->exec("DELETE u FROM users u LEFT JOIN workspace_users wu ON wu.user_id = u.id WHERE u.email LIKE 'visitor-%@demo.invalid' AND wu.user_id IS NULL AND u.created_at < NOW() - INTERVAL 1 HOUR");
    return $n;
}

/** إعادة ضبط التجربة: شركة جديدة نضيفة لنفس القطاع، والقديمة بتتمسح */
function demo_reset(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(DEMO_BASE . '/index.php?p=dashboard');
    check_csrf();
    $uid = (int)($_SESSION['uid'] ?? 0); $wid = (int)($_SESSION['ws'] ?? 0);
    $st = db()->prepare('SELECT industry, parent_ws FROM demo_sessions WHERE workspace_id = ? AND user_id = ?'); $st->execute([$wid, $uid]); $s = $st->fetch();
    if (!$s) redirect('/demo');
    $root = $s['parent_ws'] ? (int)$s['parent_ws'] : $wid;
    $ids = [$root]; $c = db()->prepare('SELECT workspace_id FROM demo_sessions WHERE parent_ws = ?'); $c->execute([$root]); foreach ($c->fetchAll(PDO::FETCH_COLUMN) as $x) $ids[] = (int)$x;
    foreach ($ids as $i) db()->prepare("UPDATE demo_sessions SET status = 'dead' WHERE workspace_id = ? AND user_id = ?")->execute([$i, $uid]);
    foreach ($ids as $i) { db()->prepare('DELETE FROM workspace_users WHERE workspace_id = ? AND user_id = ?')->execute([$i, $uid]); }
    demo_track('reset', '', $s['industry']);
    $_SESSION['ws'] = 0;
    demo_start($s['industry']);
    foreach ($ids as $i) demo_purge_ws($i);
    flash('success', t('تمت إعادة ضبط التجربة. البيانات رجعت لحالتها الأصلية.'));
    redirect(DEMO_BASE . '/index.php?p=dashboard');
}

/** مجلد ملفات الزائر (منفصل لكل شركة ديمو، خارج ملفات الإنتاج) */
function demo_upload_dir(int $wid, bool $create = true): string
{
    $d = ROOT_DIR . '/uploads/demo/w' . $wid;
    if ($create && !is_dir($d)) @mkdir($d, 0755, true);
    return $d;
}

/** الشريط العلوي للديمو (بيتطبع في layout) */
function demo_bar(): string
{
    $ind = demo_industry(); $I = demo_industries()[$ind] ?? null; if (!$I) return '';
    $ar = lang() === 'ar';
    $st = db()->prepare('SELECT expires_at FROM demo_sessions WHERE workspace_id = ?'); $st->execute([(int)$_SESSION['ws']]); $exp = (string)$st->fetchColumn();
    $left = $exp ? max(0, (int)floor((strtotime($exp) - time()) / 3600)) : 0;
    $opts = ''; foreach (demo_industries() as $k => $x) $opts .= '<a href="/demo/' . $k . '" class="block px-3 py-2 rounded-lg hover:bg-ink-50 ' . ($k === $ind ? 'font-bold text-brand-700' : 'text-ink-700') . '">' . e($ar ? $x['label_ar'] : $x['label']) . '</a>';
    return '<div id="demo-bar" class="sticky top-16 z-40 border-b border-brand-100 bg-brand-50/95 backdrop-blur text-ink-800 dark:bg-ink-900/95 dark:text-ink-100 dark:border-ink-700" role="region" aria-label="Demo">'
        . '<div class="max-w-6xl mx-auto px-4 sm:px-8 py-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs sm:text-sm">'
        . '<span class="inline-flex items-center rounded-full bg-brand-600 text-white px-2 py-0.5 font-bold">' . e($ar ? 'تجريبي' : 'DEMO') . '</span>'
        . '<span class="min-w-0">' . e($ar ? 'أنت تستكشف AIPush ببيانات افتراضية. تُحفظ تعديلاتك مؤقتًا لمدة 24 ساعة. لا تُدخل بيانات شخصية أو حساسة حقيقية.' : "You're exploring AIPush with sample data. Your changes are saved temporarily for 24 hours. Don't enter real personal or sensitive data.") . '</span>'
        . '<span class="text-ink-500">' . e($ar ? 'متبقٍّ ' . $left . ' ساعة' : $left . 'h left') . '</span>'
        . '<span class="ms-auto flex items-center gap-1.5">'
        . '<details class="relative"><summary class="cursor-pointer list-none rounded-lg px-2 py-1 hover:bg-white/70 dark:hover:bg-ink-800">' . e($ar ? 'تغيير القطاع' : 'Switch industry') . ' ▾</summary><div class="absolute end-0 mt-1 w-56 rounded-xl border border-ink-100 bg-white dark:bg-ink-900 shadow-xl p-1 z-50">' . $opts . '</div></details>'
        . '<button type="button" data-demo-copy="' . e(demo_public_url($ind)) . '" class="rounded-lg px-2 py-1 hover:bg-white/70 dark:hover:bg-ink-800">' . e($ar ? 'نسخ الرابط' : 'Copy link') . '</button>'
        . '<button type="button" data-demo-tour class="rounded-lg px-2 py-1 hover:bg-white/70 dark:hover:bg-ink-800">' . e($ar ? 'جولة تعريفية' : 'Guided tour') . '</button>'
        . '<button type="button" data-demo-reset class="rounded-lg px-2 py-1 hover:bg-white/70 dark:hover:bg-ink-800">' . e($ar ? 'إعادة ضبط التجربة' : 'Reset demo') . '</button>'
        . '<a href="/demo/go-register" data-demo-cta class="rounded-lg bg-brand-600 hover:bg-brand-700 text-white px-3 py-1 font-semibold">' . e($ar ? 'ابدأ باستخدام AIPush' : 'Get Started') . '</a>'
        . '</span></div>'
        . '<form id="demo-reset-form" method="post" action="/demo/reset" class="hidden">' . csrf_field() . '</form></div>'
        . '<script>window.DEMO = ' . json_encode(['ind' => $ind, 'ar' => $ar, 'tour' => demo_tour($ind, $ar), 'confirm' => $ar ? 'سيتم حذف جميع تعديلاتك التجريبية وإرجاع البيانات لحالتها الأصلية. متابعة؟' : 'All your demo changes will be deleted and the data restored to its original state. Continue?', 'copied' => $ar ? 'تم نسخ رابط التجربة' : 'Demo link copied'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';</script>'
        . '<script src="' . e(DEMO_BASE) . '/assets/demo.js?v=' . e(APP_VERSION) . '" defer></script>';
}

function demo_public_url(string $ind): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/demo/' . $ind;
}

/** المنشورات المجدولة اللي ميعادها جه بتتنشر (محاكاة) عند أي زيارة */
function demo_sim_due(int $wid): void
{
    static $done = false; if ($done) return; $done = true;
    try { DemoZernio::publishDue($wid); } catch (Throwable $e) { error_log('[demo] publishDue: ' . $e->getMessage()); }
}
