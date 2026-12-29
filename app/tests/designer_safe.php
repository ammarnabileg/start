<?php
// المصمم: انتظار الذكاء الاصطناعي وإزالة الخلفية والصور المجانية لا يوقف بقية الصفحات. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (['ai', 'ai_jobs', 'ai_kb'] as $f) if (is_file(__DIR__ . "/../$f.php")) require_once __DIR__ . "/../$f.php";
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$bad = 0; $n = 0; $jar = tempnam(sys_get_temp_dir(), 'jar'); $db = db();
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 0, 500) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
// مزوّد وهمي يرد بعد 1.8 ثانية، ومخرج شبكة يعلّق الاتصال بمصدر الصور المدة نفسها ثم يغلقه
$dir = sys_get_temp_dir() . '/dz' . getmypid(); mkdir($dir);
file_put_contents("$dir/r.php", '<?php header("Content-Type: application/json"); if ($_SERVER["REQUEST_METHOD"] === "GET") exit(json_encode(["data" => [["id" => "gpt-4o-mini"]]])); usleep(1800000); if (strpos($_SERVER["REQUEST_URI"], "/images/") !== false) exit(json_encode(["data" => [["b64_json" => "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=="]]])); echo json_encode(["model" => "gpt-4o-mini", "choices" => [["message" => ["content" => json_encode(["title" => "ZZ title", "sub" => "s", "cta" => "c", "kind" => "offer"])], "finish_reason" => "stop"]], "usage" => ["prompt_tokens" => 1, "completion_tokens" => 1]]);');
file_put_contents("$dir/p.php", '<?php $s = stream_socket_server("tcp://127.0.0.1:8789"); while ($c = @stream_socket_accept($s, 60)) { usleep(1800000); fclose($c); }');
$srv = []; $null = [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']]; $ev = ['AI_MOCK_BASE' => 'http://127.0.0.1:8788', 'HTTPS_PROXY' => 'http://127.0.0.1:8789', 'https_proxy' => 'http://127.0.0.1:8789', 'NO_PROXY' => '127.0.0.1', 'no_proxy' => '127.0.0.1', 'PHP_CLI_SERVER_WORKERS' => '4'] + getenv();
foreach ([['-S', '127.0.0.1:8788', "$dir/r.php"], ["$dir/p.php"], ['-S', '127.0.0.1:8787', '-t', dirname(__DIR__, 2)]] as $a) $srv[] = proc_open(array_merge([PHP_BINARY], $a), $null, $pp, null, $ev);
register_shutdown_function(function () use (&$srv, $dir) { foreach ($srv as $x) if (is_resource($x)) proc_terminate($x); @unlink("$dir/r.php"); @unlink("$dir/p.php"); @rmdir($dir); }); usleep(700000);
$req = function (string $q, $post = null) use ($jar) { $c = curl_init('http://127.0.0.1:8787/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '']; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post]; curl_setopt_array($c, $o); return $c; };
$web = function (string $q, $post = null) use ($req) { return (string)curl_exec($req($q, $post)); };
$csrf = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) || preg_match('/name="csrf-token" content="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$mail = 'dz' . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Dz', ?, ?, 'user')")->execute([$mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Dz', ?, 'approved', 'active', NOW())")->execute([$uid]); $wid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $uid]);
$db->prepare("INSERT INTO connectors (workspace_id, provider, credentials, settings, info, label, checked_at) VALUES (?, 'openai', ?, '{\"model\":\"gpt-4o-mini\"}', '{}', 'ZZ', NOW())")->execute([$wid, encrypt_secret(json_encode(['api_key' => 'sk-test']))]);
$web('p=pref&lang=ar'); $web('p=login', http_build_query(['_csrf' => $csrf($web('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1'])); $h = $web('p=designer'); $t = $csrf($h); $is('page opens', $t !== '' && strpos($h, 'dz-props') !== false, true);
file_put_contents("$dir/i.png", base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
foreach (['ai' => ['action' => 'ai', 'mode' => 'design', 'topic' => 'ZZ'], 'rembg' => ['action' => 'rembg', 'file' => new CURLFile("$dir/i.png", 'image/png', 'i.png')], 'stock' => ['action' => 'stock', 'q' => 'zz' . getmypid()]] as $nm => $p) {
    $a = $req('p=designer', $p + ['_csrf' => $t]); $b = $req('p=account'); $mh = curl_multi_init(); curl_multi_add_handle($mh, $a); $t0 = microtime(true); $in = false; $tb = 0; $on = 1;
    do { curl_multi_exec($mh, $on); curl_multi_select($mh, 0.05); if (!$in && microtime(true) - $t0 > 0.6) { curl_multi_add_handle($mh, $b); $in = true; $on = 1; } while ($i = curl_multi_info_read($mh)) if ($i['handle'] === $b) $tb = microtime(true) - $t0; } while ($on);
    $ta = microtime(true) - $t0; $raw = (string)curl_multi_getcontent($a); echo sprintf("%s: %.1f s, another page after %.1f s\n", $nm, $ta, $tb);
    $is("07 another page opens during $nm", [$ta > 1.7, $tb > 0 && $tb < $ta - 0.6], [true, true]); $j = json_decode(substr($raw, (int)strpos($raw, '{')), true) ?: [];
    $is("07 $nm answers", $nm === 'stock' ? !empty($j['error']) : !empty($j['ok']), true); if (getenv("DBG")) echo mb_substr($raw, 0, 400), "\n"; if ($nm === 'ai') $is('07 the text comes back', $j['title'] ?? '', 'ZZ title');
}
$is('07 still signed in', strpos($web('p=designer'), 'dz-props') !== false, true); unlink("$dir/i.png"); @unlink($jar);
echo $bad ? "designer_safe: $bad failed of $n\n" : "designer_safe: OK ($n checks)\n"; exit($bad ? 1 : 0);
