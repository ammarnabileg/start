<?php
/** CLI بس: يشغّل كل المصادر العامة دلوقتي ويكتب الحالة. php tnd_feeds_run.php <token> [rm] -> assets/diag-<token>.json */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$tok = preg_replace('/[^a-f0-9]/', '', (string)($argv[1] ?? '')); if (strlen($tok) < 24) exit(1);
$root = dirname(__DIR__, 2); $out = $root . '/assets/diag-' . $tok . '.json';
if (($argv[2] ?? '') === 'rm') { @unlink($out); exit; }
@set_time_limit(0);
require $root . '/app/core.php'; require_once $root . '/app/modules/tenders.php';
$st = tndf_run(tndf_list());
$pdo = db();
$r = ['feeds' => $st, 'backfill' => setting('tenders_etimad_backfill', ''),
  'active_by_country' => $pdo->query("SELECT country, COUNT(*) n FROM tenders WHERE deadline >= NOW() OR (deadline IS NULL AND last_seen > NOW() - INTERVAL 14 DAY) GROUP BY country ORDER BY n DESC")->fetchAll(PDO::FETCH_KEY_PAIR),
  'etimad_active' => $pdo->query("SELECT COUNT(*) FROM tenders WHERE src='etimad' AND deadline >= NOW()")->fetchColumn()];
if (function_exists('tnd_feed_export')) tnd_feed_export(true);
file_put_contents($out, json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); echo "ok\n";
