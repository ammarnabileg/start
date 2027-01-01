<?php
/* الصفحة العامة للزائر: تفتح باللغتين والوضعين، ونموذج التحليل كامل، ولا موارد خارجية، وكل رابط داخلي يصل إلى قسم موجود */
$base = getenv('TEST_BASE2'); $n = 0; $bad = 0; $ok = function (string $k, bool $v) use (&$n, &$bad) { $n++; if (!$v) { $bad++; echo "FAIL $k\n"; } };
foreach (['ar', 'en'] as $l) foreach (['light', 'dark'] as $m) {
    $c = curl_init($base . '/index.php?p=home'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_COOKIE => "lang=$l; theme=$m"]); $h = (string)curl_exec($c); $k = "$l $m ";
    $ok($k . 'opens', curl_getinfo($c, CURLINFO_RESPONSE_CODE) === 200 && strpos($h, '</html>') !== false); $ok($k . 'no server error text', !preg_match('/(Warning|Notice|Fatal error|Deprecated)<?\/?b?>?:/', $h));
    $ok($k . 'language', (bool)preg_match('/<html[^>]*lang="' . $l . '"/', $h)); $ok($k . 'one main title', substr_count($h, '<h1') === 1); $ok($k . 'light styles only', strpos($h, 'home-base.css') !== false && !preg_match('#assets/(app|ds|thseen)\.css#', $h));
    foreach (['u', 'c', 'l', 'f', '_csrf'] as $f) $ok($k . "analysis field $f", strpos($h, 'name="' . $f . '"') !== false);
    foreach (['og:title', 'name="description"', 'p=login', '<noscript>'] as $x) $ok($k . $x, strpos($h, $x) !== false);
    preg_match_all('/href="#([\w-]+)"/', $h, $a); foreach (array_unique($a[1]) as $x) $ok($k . "#$x exists", strpos($h, 'id="' . $x . '"') !== false);
    preg_match_all('/\sid="([^"]+)"/', $h, $a); $ok($k . 'ids do not repeat', count($a[1]) === count(array_unique($a[1])));
    preg_match_all('/<(?:script|img|iframe)[^>]*\ssrc="(https?:)?\/\/([^"\/]+)/', $h, $a); $ok($k . 'no outside files', array_diff($a[2], [parse_url($base, PHP_URL_HOST) . ':' . parse_url($base, PHP_URL_PORT)]) === []);
    $ok($k . 'five demos say illustrative', substr_count($h, 'class="hn-ex"') === 11);
    preg_match('/<script type="application\/json" id="hd">(.*?)<\/script>/s', $h, $a); $ok($k . 'demo data reads', is_array(json_decode($a[1] ?? '', true)));
}
/* ألوان موقع الزائر: لا يُقرأ عنوان داخلي ولا اسم بلا نطاق، ولا يمر طلب بلا رمز الحماية */
$jar = tempnam(sys_get_temp_dir(), 'hl'); $rq = function (?array $post) use ($base, $jar): array { $c = curl_init($base . '/index.php?p=' . ($post ? 'grow' : 'home')); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar] + ($post ? [CURLOPT_POSTFIELDS => http_build_query($post)] : [])); $b = (string)curl_exec($c); $r = [curl_getinfo($c, CURLINFO_RESPONSE_CODE), $b]; unset($c); return $r; };
preg_match('/name="_csrf" value="([^"]+)"/', $rq(null)[1], $m); $tk = $m[1] ?? '';
foreach (['localhost', '10.0.0.1', 'http://169.254.169.254/x', 'http://[::1]/', 'file:///etc/passwd', 'a b.com', ''] as $u) { $r = $rq(['_csrf' => $tk, 'look' => $u]); $ok("look refuses $u ({$r[0]})", $r[0] === 422 && isset(json_decode($r[1], true)['error'])); }
$r = $rq(['look' => 'example.com']); $ok('look needs the form token', $r[0] !== 200 || strpos($r[1], '"color"') === false); @unlink($jar);
echo $bad ? "home_safe: $bad failed\n" : "home_safe OK ($n checks)\n"; exit($bad ? 1 : 0);
