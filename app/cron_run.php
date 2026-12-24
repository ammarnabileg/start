<?php
/**
 * سطر الأوامر فقط: مهمة Plesk المجدولة للتشغيل الدوري العام للمنصة (كل ساعة).
 * تعمل مباشرة لا عبر الويب، لأن بوابة الخادم تقطع أي طلب بعد 5 دقائق، ولا يُكتب الرمز في جدول المهام.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'shohad.com';
$_SERVER += ['REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '127.0.0.1'];
$_SERVER['HTTPS'] = 'on'; $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $_SERVER['REQUEST_URI'] = '/index.php'; // روابط الرسائل والإشعارات
chdir(dirname(__DIR__)); ob_start();
require __DIR__ . '/core.php';
if (defined('DEMO_MODE') && DEMO_MODE) exit(1);
require __DIR__ . '/zernio.php';
require __DIR__ . '/views/render.php';
foreach (glob(__DIR__ . '/modules/*.php') as $m) require_once $m;
ob_end_clean();
$_GET['token'] = (string)setting('cron_token', '');
$cronT = microtime(true); $cronOut = '';
save_setting('cron_last_out', json_encode(['at' => gmdate('c'), 'sec' => 0, 'done' => 0, 'out' => '']));
ob_start(function (string $b) use (&$cronOut) { $cronOut .= $b; return $b; }, 1);
register_shutdown_function(function () use (&$cronOut, $cronT) {
    while (ob_get_level() > 0) @ob_end_flush();
    $e = error_get_last(); $bad = $e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true) ? ' | ' . $e['message'] : '';
    try { save_setting('cron_last_out', json_encode(['at' => gmdate('c'), 'sec' => (int)(microtime(true) - $cronT), 'done' => str_starts_with($cronOut, 'ok') ? 1 : 0, 'out' => mb_substr($cronOut . $bad, 0, 6000)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); } catch (Throwable $t) {}
});
require __DIR__ . '/pages/cron.php';
