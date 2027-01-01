<?php
/* رقم غير المقروء: آخر قيمة تبقى عند الفشل المؤقت، والمحاولات تتباعد، والسجل لا يتكرر. Microsoft هنا خدمة وهمية على نسخة مؤقتة من الكود */
$S = dirname(__DIR__, 2); $T = sys_get_temp_dir() . '/nu' . getmypid(); $P = 8797;
if (getenv('NU_SITE') === false) {
    mkdir($T); exec('cp -r ' . escapeshellarg("$S/app") . ' ' . escapeshellarg("$S/config.php") . ' ' . escapeshellarg($T)); $f = "$T/app/net.php"; $c = file_get_contents($f); $r = str_replace('curl_init() : curl_init($url)', "curl_init() : curl_init(preg_replace('~^https://(?:graph|login)\\.microsoft(?:online)?\\.com~', 'http://127.0.0.1:$P', \$url))", $c, $k);
    if ($k !== 1) { echo "nav_unread_safe: net.php changed\n"; exit(1); } file_put_contents($f, $r);
    file_put_contents("$T/m.php", '<?php $d = __DIR__; $u = urldecode($_SERVER["REQUEST_URI"]); $k = strpos($u, "/token") ? "token" : (strpos($u, "/me/chats") ? "chats" : "inbox"); file_put_contents("$d/hits", $k . "\n", FILE_APPEND); $s = json_decode(file_get_contents("$d/s.json"), true); $a = substr($_SERVER["HTTP_AUTHORIZATION"] ?? "", 7); if (!empty($s["slow"])) sleep((int)$s["slow"]); [$c, $b] = $s[$k]; if ($k !== "token" && ($s["only"] ?? $a) !== $a) [$c, $b] = [401, []]; http_response_code($c); echo json_encode($b);');
    $p = proc_open(['php', '-S', "127.0.0.1:$P", "$T/m.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $x); usleep(500000);
    passthru('NU_SITE=' . escapeshellarg($T) . ' php -d error_log=' . escapeshellarg("$T/log") . ' ' . escapeshellarg(__FILE__), $rc); proc_terminate($p); exec('rm -rf ' . escapeshellarg($T)); exit($rc);
}
$T = getenv('NU_SITE'); $_SERVER['HTTP_HOST'] = '127.0.0.1'; ob_start(); chdir($T); require 'app/core.php'; foreach (['zernio', 'ai', 'connectors', 'mailer'] as $q) if (is_file("app/$q.php")) require_once "app/$q.php"; foreach (glob('app/modules/*.php') as $m) require_once $m; ob_end_clean(); ini_set('error_log', "$T/log"); ini_set('log_errors', '1');
$n = 0; $bad = 0; $is = function (string $k, $got, $want) use (&$n, &$bad) { $n++; if ($got !== $want) { $bad++; echo "FAIL $k: ", json_encode($got), ' wanted ', json_encode($want), "\n"; } };
$mock = function (array $s) use ($T) { file_put_contents("$T/s.json", json_encode($s + ['token' => [200, ['access_token' => 'new', 'refresh_token' => 'r2', 'expires_in' => 3600]], 'chats' => [200, ['value' => []]], 'inbox' => [200, ['unreadItemCount' => 7]]])); file_put_contents("$T/hits", ''); };
$hits = function () use ($T) { return substr_count(file_get_contents("$T/hits"), "\n"); }; $log = function () use ($T) { return substr_count((string)@file_get_contents("$T/log"), 'nav_unread'); };
$age = function (int $s, string $k = '%') { $x = db()->prepare('SELECT k, v FROM mi_cache WHERE k LIKE ?'); $x->execute([$k]); foreach ($x->fetchAll() as $r) { $v = json_decode(gzuncompress($r['v']), true); if (!is_array($v) || !isset($v['f'])) continue; $v['at'] -= $s; if (isset($v['u'])) $v['u'] -= $s; mi_cache_put($r['k'], $v); } };
$U = 990077; $W = 990078; db()->prepare("INSERT INTO workspaces (id, name) VALUES (?, 'nu')")->execute([$W]); save_connector(db(), $W, 'microsoft', ['client_id' => 'i', 'client_secret' => 's', 'tenant' => 't']); $chat = ['value' => [['id' => 'c1', 'lastMessagePreview' => ['createdDateTime' => '2026-01-02T00:00:00Z', 'from' => ['user' => ['id' => 'x']]], 'viewpoint' => ['lastMessageReadDateTime' => '2026-01-01T00:00:00Z']]]];
$tm = function (string $r = 'r1', int $exp = 3000) use ($U, $W) { tm_put($U, ['ws' => $W, 'lvl' => 1, 'tid' => '', 'name' => 'n', 'id' => 'me', 'email' => 'a@b.test', 'access' => 'old', 'refresh' => $r, 'exp' => time() + $exp]); unset($GLOBALS['__settings']); };
$is('no link', nu_teams($U, false), null); $tm(); $mock(['chats' => [200, $chat]]);
$is('first read', [nu_teams($U, false), $hits()], [['c1'], 1]); $is('cached', [nu_teams($U, false), $hits()], [['c1'], 1]);
foreach ([429, 503, 500] as $c) { $age(61); $mock(['chats' => [$c, []]]); $L = $log(); $is("$c keeps the last value", [nu_teams($U, false), nu_teams($U, true), nu_teams($U, false), $hits()], [['c1'], ['c1'], ['c1'], 1]); $is("$c logged once", $log() - $L, 1); $age(61); nu_teams($U, false); $is("$c same reason not logged again", $log() - $L, 1); $age(1000); $mock(['chats' => [200, $chat]]); $is("after $c", nu_teams($U, false), ['c1']); }
$age(61); $mock(['chats' => [503, []]]); nu_teams($U, false); $age(3700); $is('too old to show', nu_teams($U, false), null);
$age(5000); $mock(['chats' => [200, $chat], 'only' => 'new']); $is('revoked token is renewed at once', [nu_teams($U, false), $hits()], [['c1'], 3]);
$age(61); $mock(['chats' => [403, []]]); $is('no permission shows a mark, one request', [nu_teams($U, false), nu_teams($U, false), $hits()], [false, false, 1]); $age(900); $is('and waits an hour', [nu_teams($U, false), $hits()], [false, 1]);
$tm('r9'); $mock(['chats' => [200, $chat]]); $is('linked again: read at once', nu_teams($U, false), ['c1']);
$age(61); $tm('r9', -5); $mock(['token' => [400, ['error' => 'invalid_grant', 'error_description' => 'AADSTS50173: secret-text']]]); $is('expired link', nu_teams($U, false), false); $is('log has the code, not the reply', [strpos(file_get_contents("$T/log"), 'AADSTS50173') !== false, strpos(file_get_contents("$T/log"), 'secret-text')], [true, false]);
tm_forget($U); unset($GLOBALS['__settings']); $is('unlinked', nu_teams($U, false), null);
$put = function (string $em) use ($U, $W) { uc_mail_put($U, ['type' => 'ms', 'ws' => $W, 'email' => $em, 'name' => '', 'access' => 'old', 'refresh' => 'r1', 'exp' => time() + 3000, 'scope' => 'Mail.Read']); unset($GLOBALS['__settings']); };
$put('a@b.test'); $mock([]); $is('mail', [nu_mail($U, 0, false), nu_mail($U, 0, false), $hits()], [7, 7, 1]);
$age(61, 'mail|%'); $mock(['inbox' => [429, []]]); $is('mail 429 keeps the last number', [nu_mail($U, 0, false), nu_mail($U, 0, false), $hits()], [7, 7, 1]);
$age(100, 'mail|%'); $mock(['only' => 'new']); $is('mail revoked token', [nu_mail($U, 0, false), $hits()], [7, 3]);
$age(61, 'mail|%'); $mock(['slow' => 10]); $t = microtime(true); $is('slow Microsoft', nu_mail($U, 0, false), 7); $is('slow stops early', microtime(true) - $t < 9.5, true);
usleep(2500000); $age(61, 'mail|%'); $mock(['inbox' => [403, []]]); $is('mail without permission: no number', nu_mail($U, 0, false), null);
echo $bad ? "nav_unread_safe: $bad failed\n" : "nav_unread_safe OK ($n checks)\n"; exit($bad ? 1 : 0);
