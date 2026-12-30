<?php
/**
 * Demo Engine — نقطة البداية (تتحمّل قبل core.php).
 * الديمو بيشتغل بنفس كود المنصة بالكامل، بس على قاعدة بيانات منفصلة تمامًا (config['demo'])
 * وجلسة منفصلة (كوكي باسم مختلف ومسار /demo/). وضع الديمو بيتحدد من مسار الطلب بس (/demo/...)،
 * وده آمن: الوضع ده بيقلّل الصلاحيات (بيحوّل لقاعدة الديمو) ومايقدرش يفتح الإنتاج أبدًا.
 */
$__demoPath = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
define('DEMO_MODE', PHP_SAPI !== 'cli' ? (bool)preg_match('#^/demo(/|$)#', $__demoPath) : getenv('AIPUSH_DEMO_CLI') === '1');
define('DEMO_BASE', '/demo/app');
if (DEMO_MODE) { $__dt = dirname(__DIR__, 2) . '/uploads/demo/_tmp'; if (!is_dir($__dt)) @mkdir($__dt, 0750, true); if (is_dir($__dt)) putenv('TMPDIR=' . $__dt); } // ملفات مؤقتة منفصلة
// في الديمو: قفل كل الاتصالات عبر PHP streams (file_get_contents/fopen لروابط خارجية). cURL متقفل في net_curl_init.
if (DEMO_MODE) foreach (['http', 'https', 'ftp', 'ftps'] as $__w) if (in_array($__w, stream_get_wrappers(), true)) @stream_wrapper_unregister($__w);

/** وقف آمن: الديمو مش متاح (من غير أي رجوع للإنتاج) */
function demo_unavailable(string $why = ''): void
{
    if (PHP_SAPI === 'cli') { fwrite(STDERR, "demo unavailable: $why\n"); exit(2); }
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ungiz.com Demo</title>'
        . '<div style="font-family:system-ui,sans-serif;max-width:520px;margin:15vh auto;text-align:center;padding:0 16px">'
        . '<h1 style="font-size:22px">البيئة التجريبية غير متاحة حاليًا</h1><p style="color:#64748b">The demo environment is temporarily unavailable.</p>'
        . '<p><a href="/" style="color:#2563eb">ungiz.com</a></p></div>';
    exit;
}

/** إعدادات الديمو: قاعدة بيانات ومفتاح تشفير مستقلين. أي إعداد ناقص أو بيشاور على قاعدة الإنتاج = إيقاف */
function demo_config_from(array $base): array
{
    $d = $base['demo'] ?? null;
    if (!is_array($d) || empty($d['enabled'])) demo_unavailable('disabled');
    foreach (['db_host', 'db_name', 'db_user', 'db_pass'] as $k) if (!isset($d[$k]) || $d[$k] === '') demo_unavailable('missing ' . $k);
    if ($d['db_name'] === ($base['db_name'] ?? null) && $d['db_host'] === ($base['db_host'] ?? null)) demo_unavailable('demo db equals production db');
    if ($d['db_user'] === ($base['db_user'] ?? null)) demo_unavailable('demo db user equals production user');
    return [
        'db_host' => $d['db_host'], 'db_port' => (int)($d['db_port'] ?? 3306), 'db_name' => $d['db_name'], 'db_user' => $d['db_user'], 'db_pass' => $d['db_pass'],
        // مفتاح تشفير مختلف عن الإنتاج (مشتق لو مش متحدد) — مفيش أسرار حقيقية في الديمو أصلًا
        'app_key' => (string)($d['app_key'] ?? base64_encode(hash('sha256', 'aipush-demo|' . (string)($base['app_key'] ?? ''), true))),
        'demo' => $d,
    ];
}
