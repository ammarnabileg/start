<?php
/**
 * تنظيف البيئة التجريبية (Cron): حذف التجارب المنتهية فعليًا + تجهيز مجموعة الشركات الجاهزة + بناء قوالب اليوم.
 * التشغيل (كل 10 دقائق مثلًا):  php /path/to/app/demo/cleanup.php
 * بيشتغل على قاعدة الديمو بس (AIPUSH_DEMO_CLI=1)، ولو إعدادات الديمو ناقصة بيقف من غير ما يلمس الإنتاج.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
putenv('AIPUSH_DEMO_CLI=1');
$root = dirname(__DIR__, 2);
require $root . '/app/demo/boot.php';
require $root . '/app/core.php';
require $root . '/app/zernio.php';
require $root . '/app/demo/engine.php';
date_default_timezone_set('UTC');
$lock = fopen(sys_get_temp_dir() . '/aipush_demo_cleanup.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) { echo "already running\n"; exit(0); }
$t0 = microtime(true);
demo_db_init();
$purged = demo_purge_expired(500);
foreach (array_keys(demo_industries()) as $ind) if (!in_array($ind, demo_cfg()['disabled'], true)) demo_template_ensure($ind);
$made = demo_pool_fill(40000);
// بقايا ملفات الرفع لشركات مش موجودة
$live = array_flip(array_map('intval', db()->query('SELECT workspace_id FROM demo_sessions')->fetchAll(PDO::FETCH_COLUMN)));
foreach (glob($root . '/uploads/demo/w*', GLOB_ONLYDIR) ?: [] as $d) { $w = (int)substr(basename($d), 1); if (!isset($live[$w])) { foreach (glob($d . '/*') ?: [] as $f) @unlink($f); @rmdir($d); } }
db()->exec('DELETE FROM demo_events WHERE day < CURDATE() - INTERVAL 180 DAY');
save_setting('demo_cleanup_last', json_encode(['at' => gmdate('c'), 'purged' => $purged, 'pool_made' => $made, 'ms' => (int)((microtime(true) - $t0) * 1000)]));
echo "purged=$purged pool_made=$made ms=" . (int)((microtime(true) - $t0) * 1000) . "\n";
