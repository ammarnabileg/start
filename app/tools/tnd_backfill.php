<?php
/** CLI بس: سحب تعويضي من اعتماد لآخر 3 شهور (مرة واحدة) */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
@set_time_limit(0);
require dirname(__DIR__) . '/core.php';
require_once dirname(__DIR__) . '/modules/tenders.php';
if (defined('DEMO_MODE') && DEMO_MODE) exit(1);
echo json_encode(tnd_etimad_backfill(5, 400)), "\n";
if (function_exists('tnd_feed_export')) tnd_feed_export(true);
