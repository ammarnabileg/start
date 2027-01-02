<?php
/** سياسة المحتوى: لا معالج حدث داخل HTML، ولا سكربت مضمن بلا رمز، ولا سكربت من موقع آخر. فحص للشيفرة وحدها، بلا قاعدة ولا خادم */
if (PHP_SAPI !== 'cli') exit;
$R = dirname(__DIR__, 2); $bad = 0; $n = 0; $say = function (string $f, int $l, string $w, string $x) use (&$bad, $R) { $bad++; echo 'FAIL ' . substr($f, strlen($R) + 1) . ":$l $w: " . mb_substr(trim($x), 0, 120) . "\n"; };
$files = array_merge([$R . '/index.php', $R . '/setup.php'], glob($R . '/app/*.php'), glob($R . '/app/{pages,views,modules,demo}/*.php', GLOB_BRACE), glob($R . '/assets/*.js'));
foreach ($files as $f) {
    $n++; $js = substr($f, -3) === '.js';
    foreach (explode("\n", (string)file_get_contents($f)) as $i => $l) {
        if (preg_match('/<[a-z][a-z0-9]*\b(?:[^<>]|<\?.*?\?>)*?\son(click|change|input|error|load|submit|keydown|keyup|focus|blur|toggle|mouse\w+|pointer\w+)\s*=\s*\\\\?["\']/i', $l, $m)) $say($f, $i + 1, 'inline handler', $m[0]);
        if (!$js && preg_match_all('/<script(?=[\s>])(?![^>]*(?:src=|csp_nz|ld\+json|ld\\\\\+json|application\/json))(?!\[|\\\\b|\' \. csp_nz)[^>]*>/', $l, $m)) foreach ($m[0] as $x) $say($f, $i + 1, 'script without a nonce', $x);
        if (preg_match('/<script[^>]+src=["\']https?:|\.src\s*=\s*["\']https?:\/\/[^"\']+\.js|import\(["\']https?:/', $l, $m)) $say($f, $i + 1, 'outside script', $m[0]);
    }
}
echo $bad ? "$bad failed\n" : "OK content policy: $n files\n"; exit($bad ? 1 : 0);
