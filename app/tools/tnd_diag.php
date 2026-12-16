<?php
/** CLI بس: تشخيص سحب المنافسات. php tnd_diag.php <token> يكتب assets/diag-<token>.json ، و php tnd_diag.php <token> rm يمسحه */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$tok = preg_replace('/[^a-f0-9]/', '', (string)($argv[1] ?? ''));
if (strlen($tok) < 24) exit(1);
$root = dirname(__DIR__, 2); $out = $root . '/assets/diag-' . $tok . '.json';
if (($argv[2] ?? '') === 'rm') { @unlink($out); exit; }
require $root . '/app/core.php'; require_once $root . '/app/modules/tenders.php';
$pdo = db(); $r = [];
$q = fn($s) => $pdo->query($s)->fetchAll(PDO::FETCH_ASSOC);
$r['by_src'] = $q("SELECT src, COUNT(*) total, SUM(deadline>=NOW()) active, MIN(CASE WHEN deadline>=NOW() THEN published_at END) oldest_pub_active, MAX(first_seen) last_new FROM tenders GROUP BY src");
$r['etimad_active_by_pubmonth'] = $q("SELECT DATE_FORMAT(published_at,'%Y-%m') m, COUNT(*) n FROM tenders WHERE src='etimad' AND deadline>=NOW() GROUP BY m ORDER BY m");
$r['etimad_null_deadline'] = $q("SELECT COUNT(*) n FROM tenders WHERE src='etimad' AND deadline IS NULL");
$r['settings'] = $q("SELECT name, LEFT(value,300) v FROM settings WHERE name LIKE 'tenders_%' OR name LIKE 'cron_last%' OR name LIKE 'cron_ran%'");
$r['env_off'] = getenv('TND_ETIMAD_OFF');
foreach ([1, 2, 4, 5] as $w) {
    try {
        $url = tnd_etimad_base() . '/Tender/AllSupplierTendersForVisitorAsync?' . http_build_query(['PageSize' => 24, 'PageNumber' => 1, 'PublishDateId' => $w, 'TenderCategory' => 0]);
        $ch = net_curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_HTTPHEADER => ['User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/141.0.0.0 Safari/537.36', 'Accept: application/json', 'X-Requested-With: XMLHttpRequest', 'Referer: ' . tnd_etimad_base() . '/Tender/AllTendersForVisitor']]);
        $raw = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $j = json_decode($raw, true);
        $r['api'][$w] = ['code' => $code, 'meta' => is_array($j) ? array_diff_key($j, ['data' => 1]) : mb_substr($raw, 0, 200), 'rows' => is_array($j['data'] ?? null) ? count($j['data']) : null,
            'sample_keys' => isset($j['data'][0]) ? array_keys($j['data'][0]) : null];
    } catch (Throwable $e) { $r['api'][$w] = $e->getMessage(); }
    usleep(900000);
}
file_put_contents($out, json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "ok\n";
