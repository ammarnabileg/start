<?php
/**
 * سطر الأوامر فقط: السحب اليومي للمنافسات وترسيات العقود لمركز المؤشرات (مهمة مجدولة في Plesk).
 * لا يشغّل التشغيل الدوري العام للمنصة (الردود والتنبيهات والنشر).
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'shohad.com';
require __DIR__ . '/core.php';
foreach (glob(__DIR__ . '/modules/*.php') as $m) require_once $m;
if (defined('DEMO_MODE') && DEMO_MODE) exit(1);
$lock = fopen(sys_get_temp_dir() . '/aipush_market_daily.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { echo "busy\n"; exit(0); }
$t = microtime(true); $n = function () { return (int)db()->query('SELECT COUNT(*) FROM tenders')->fetchColumn(); }; $b = $n();
$out = mi_refresh();
try { sleep(20); $w = tb_awarded_walk(); $out[] = 'etimad awarded list: pages ' . $w['pages'] . ' awarded ' . $w['aw'] . ' marked ' . $w['mark'] . ($w['end'] ? '' : ' (partial)'); } catch (Throwable $e) { $out[] = 'etimad awarded list: ' . mb_substr($e->getMessage(), 0, 120); } // من أُعلن فائزها: يُسأل عنها أولًا
save_setting('market_daily_last', json_encode(['at' => gmdate('c'), 'sec' => (int)(microtime(true) - $t), 'new' => $n() - $b, 'out' => $out], JSON_UNESCAPED_UNICODE));
echo gmdate('c'), ' new ', $n() - $b, ' in ', (int)(microtime(true) - $t), "s\n", implode("\n", $out), "\n";
