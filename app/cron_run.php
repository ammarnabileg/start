<?php
/**
 * سطر الأوامر فقط: مهمة Plesk المجدولة للتشغيل الدوري العام للمنصة (كل ساعة).
 * تطلب صفحة cron بالرمز المحفوظ في الإعدادات، فلا يُكتب الرمز في جدول المهام.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'shohad.com';
require __DIR__ . '/core.php';
if (defined('DEMO_MODE') && DEMO_MODE) exit(1);
$t = microtime(true); $before = (string)setting('cron_last_run', '');
$ch = net_curl_init('https://' . $_SERVER['HTTP_HOST'] . '/index.php?p=cron&token=' . rawurlencode((string)setting('cron_token', '')));
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 620, CURLOPT_CONNECTTIMEOUT => 15]);
$body = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
save_setting('cron_last_out', json_encode(['at' => gmdate('c'), 'sec' => (int)(microtime(true) - $t), 'http' => $code, 'out' => mb_substr($code === 200 ? $body : '', 0, 6000)], JSON_UNESCAPED_UNICODE));
echo gmdate('c'), ' http=', $code, ' in ', (int)(microtime(true) - $t), "s\n", $code === 200 ? $body : '';
