<?php
/** CLI بس: يجرّب قايمة مواقع منافسات من السيرفر الحقيقي. php tnd_probe.php <token> [rm] -> assets/diag-<token>.json */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$tok = preg_replace('/[^a-f0-9]/', '', (string)($argv[1] ?? '')); if (strlen($tok) < 24) exit(1);
$root = dirname(__DIR__, 2); $out = $root . '/assets/diag-' . $tok . '.json';
if (($argv[2] ?? '') === 'rm') { @unlink($out); exit; }
@set_time_limit(0);
$list = json_decode((string)file_get_contents(__DIR__ . '/probe_list.json'), true) ?: [];
$kw = '/(مناقص|ممارس|منافس|عطاء|عطاءات|طلب عروض|استدراج|tender|bid|rfp|rfq|rfi|procure|appel d.offres|consultation|avis|marché)/iu';
$mh = curl_multi_init(); $hs = []; $res = [];
$mk = function ($u) { $c = curl_init($u); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 12, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_ENCODING => '',
    CURLOPT_HTTPHEADER => ['User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language: ar,en;q=0.9,fr;q=0.8']]); return $c; };
foreach (array_chunk($list, 12, true) as $chunk) {
    $hs = [];
    foreach ($chunk as $i => $s) { $hs[$i] = $mk($s['url']); curl_multi_add_handle($mh, $hs[$i]); }
    do { curl_multi_exec($mh, $run); curl_multi_select($mh, 1); } while ($run > 0);
    foreach ($hs as $i => $c) {
        $b = (string)curl_multi_getcontent($c); $info = curl_getinfo($c);
        $isRss = (bool)preg_match('/<(rss|feed)[\s>]/i', substr($b, 0, 2000));
        preg_match_all('/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/isu', $b, $m, PREG_SET_ORDER);
        $hits = 0; $sample = [];
        foreach ($m as $a) { $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($a[2]), ENT_QUOTES, 'UTF-8'))); if (mb_strlen($t) >= 25 && preg_match($kw, $t)) { $hits++; if (count($sample) < 3) $sample[] = mb_substr($t, 0, 90); } }
        $res[] = ['co' => $list[$i]['co'], 'name' => $list[$i]['name'], 'url' => $list[$i]['url'], 'code' => $info['http_code'], 'final' => $info['url'], 'bytes' => strlen($b), 'ctype' => $info['content_type'], 'err' => curl_error($c),
            'rss' => $isRss, 'json' => ($b !== '' && ($b[0] === '{' || $b[0] === '[')), 'anchors' => count($m), 'hits' => $hits, 'sample' => $sample,
            'challenge' => (bool)preg_match('/cf-chl|challenge-platform|captcha|incapsula|Request unsuccessful|Access Denied/i', $b)];
        curl_multi_remove_handle($mh, $c); curl_close($c);
    }
}
file_put_contents($out, json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); echo "ok " . count($res) . "\n";
