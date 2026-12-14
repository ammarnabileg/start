<?php
/** CLI بس: يعدّ منافسات اعتماد (آخر 3 شهور) ويقارنها بقاعدتنا. php tnd_gap.php <token> يكتب assets/diag-<token>.json ، و <token> rm يمسحه */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$tok = preg_replace('/[^a-f0-9]/', '', (string)($argv[1] ?? ''));
if (strlen($tok) < 24) exit(1);
$root = dirname(__DIR__, 2); $out = $root . '/assets/diag-' . $tok . '.json';
if (($argv[2] ?? '') === 'rm') { @unlink($out); exit; }
require $root . '/app/core.php'; require_once $root . '/app/modules/tenders.php';
@set_time_limit(0); $t0 = time(); $now = time();
$r = ['done' => false, 'pages' => 0, 'fail' => 0, 'rows' => 0, 'future' => 0, 'by_status' => [], 'future_by_status' => []]; $fut = [];
$w = function () use (&$r, $out) { file_put_contents($out, json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); };
$seen = [];
for ($p = 1; $p <= 400; $p++) {
    $d = null; for ($t = 0; $t < 4; $t++) { try { $d = tnd_etimad_req(['PageSize' => 24, 'PageNumber' => $p, 'PublishDateId' => 5, 'TenderCategory' => 0]); break; } catch (Throwable $e) { sleep(3); } }
    if ($d === null) { $r['fail']++; continue; }
    $r['pages'] = $p;
    foreach ($d as $x) { $id = (int)($x['tenderId'] ?? 0); if (!$id || isset($seen[$id])) continue; $seen[$id] = 1; $r['rows']++;
        $s = (string)($x['tenderStatusName'] ?? '') . '#' . (int)($x['tenderStatusId'] ?? 0); $r['by_status'][$s] = ($r['by_status'][$s] ?? 0) + 1;
        if (strtotime((string)($x['lastOfferPresentationDate'] ?? '0')) > $now) { $r['future']++; $fut[$id] = 1; $r['future_by_status'][$s] = ($r['future_by_status'][$s] ?? 0) + 1; } }
    if ($p % 20 === 0) { $r['secs'] = time() - $t0; $w(); }
    if (count($d) < 24) break;
}
$pdo = db();
$ours = array_flip(array_map('intval', $pdo->query("SELECT ext_id FROM tenders WHERE src='etimad' AND deadline >= NOW()")->fetchAll(PDO::FETCH_COLUMN)));
$any = array_flip(array_map('intval', $pdo->query("SELECT ext_id FROM tenders WHERE src='etimad'")->fetchAll(PDO::FETCH_COLUMN)));
$r['ours_active'] = count($ours);
$r['etimad_future_missing_in_db'] = count(array_diff_key($fut, $any));
$r['etimad_future_in_db_not_active'] = count(array_diff_key(array_intersect_key($fut, $any), $ours));
$r['ours_active_not_in_etimad_future'] = count(array_diff_key($ours, $fut));
$r['sample_missing'] = array_slice(array_keys(array_diff_key($fut, $any)), 0, 10);
$r['ours_eval'] = (int)$pdo->query("SELECT COUNT(*) FROM tenders WHERE src='etimad' AND deadline < NOW() AND deadline > NOW() - INTERVAL 60 DAY")->fetchColumn();
$r['done'] = true; $r['secs'] = time() - $t0; $w();
