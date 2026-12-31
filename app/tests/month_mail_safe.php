<?php
// بريد المبيعات الشهري: قسم الحملات لمن يرى كل حسابات الشركة، والتقرير نفسه للجميع. بيانات وهمية فقط
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $db = db();
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$mk = function (string $jar, string $q, ?array $post = null) use ($base) { $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40]; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]; curl_setopt_array($c, $o); return $c; };
$web = function (string $jar, string $q, ?array $post = null) use ($mk) { $c = $mk($jar, $q, $post); curl_setopt($c, CURLOPT_COOKIEJAR, $jar); $b = (string)curl_exec($c); $GLOBALS['code'] = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c); return $b; };
$tok = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$db->exec("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Mon', 1, 'approved', 'active', NOW())"); $wid = (int)$db->lastInsertId();
$who = function (string $k, array $p) use ($db, $web, $tok, $wid): array { $r = 'owner'; if ($p) { $db->prepare('INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, ?, ?)')->execute([$wid, $k, json_encode(array_merge($p, ['_v5']))]); $r = 'r' . $db->lastInsertId(); }
    $mail = $k . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute([$k, $mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $id = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, ?, 'active')")->execute([$wid, $id, $r]); $jar = tempnam(sys_get_temp_dir(), 'jar'); $web($jar, 'p=pref&lang=ar'); $web($jar, 'p=login', ['_csrf' => $tok($web($jar, 'p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']);
    return [$id, $jar, preg_match('/"csrf":"([^"]+)"/', $web($jar, 'p=prospects'), $m) ? $m[1] : '']; };

$ctl = function (array $b) { $c = curl_init((getenv('ZERNIO_BASE') ?: 'http://127.0.0.1:8792') . '/ctl'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($b ?: new stdClass())]); return json_decode((string)curl_exec($c), true); };
save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']); $f = getenv('MOCK_SMTP');
$O = $who('Mon_boss', []); $S = $who('Mon_lim', ['crm.view', 'crm.manage', 'ads.view']); $F = $who('Mon_full', ['crm.view', 'crm.manage']); $V = $who('Mon_view', ['crm.view']); acc_perm_put($wid, $S[0], ['acc_fb1']);
$X = $who('Mon_xboss', []); $Z = $who('Mon_zteam', ['crm.view', 'crm.manage', 'team.manage']); foreach ([$X, $Z] as $u) acc_perm_put($wid, $u[0], ['acc_fb1']); // قيد قديم بقي بعد الترقية: لا يسري
$was = $ctl([])['ads'] ?? null; $cp = function (string $i, string $n, string $ac): array { return ['id' => $i, 'name' => $n, 'status' => 'active', 'b' => 100, 'ac' => $ac, 'm' => ['spend' => 90]]; };
$ctl(['ads' => ['camps' => ['c1' => $cp('c1', 'CampOther', 'act_9'), 'c2' => $cp('c2', 'CampMine', 'act_1')], 'auds' => []]]);
$old = []; foreach (['smtp_host' => '127.0.0.1', 'smtp_port' => (string)(getenv('SMTP_PORT') ?: '8796'), 'smtp_secure' => 'none', 'smtp_user' => '', 'smtp_from' => 'no-reply@test.invalid'] as $k => $v) { $old[$k] = (string)setting($k, ''); save_setting($k, $v); }
@unlink($f . '.body'); $sent = ai_as_workspace($wid, function () { return crm_monthly_report(true); }); $got = [];
foreach (explode("\n=====\n", (string)@file_get_contents($f . '.body')) as $x) { if (trim($x) === '') continue; [$to, $bd] = explode("\n", $x, 2); $t = $bd . quoted_printable_decode($bd); foreach (preg_split("/\r?\n\r?\n/", $bd) as $pt) $t .= (string)base64_decode((string)preg_replace('/\s+/', '', $pt)); $got[strstr($to, (string)getmypid(), true)] = [strpos($t, 'crm_reports') !== false, strpos($t, 'CampOther') !== false]; }
ksort($got); $is('monthly mail: who gets it, and who sees campaigns', [$sent, $got], [5, ['Mon_boss' => [true, true], 'Mon_full' => [true, true], 'Mon_lim' => [true, false], 'Mon_xboss' => [true, true], 'Mon_zteam' => [true, true]]]);
foreach ($old as $k => $v) save_setting($k, $v); $ctl(['ads' => $was]); @unlink($f . '.body');
echo $bad ? "$bad failed of $n\n" : "OK: $n monthly mail check\n"; exit($bad ? 1 : 0);
