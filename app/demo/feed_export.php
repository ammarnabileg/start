<?php
/** CLI بس: يكتب نسخة للقراءة من المنافسات الحقيقية لملف uploads/feed/tenders.json عشان الديمو يعرضها (الديمو ما بيوصلش لقاعدة الإنتاج) */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/../core.php';
require_once __DIR__ . '/../modules/tenders.php';
if (defined('DEMO_MODE') && DEMO_MODE) exit(1);
tnd_feed_export(true);
$f = tnd_feed_file();
echo is_file($f) ? 'ok ' . filesize($f) . "\n" : "no tenders\n";
