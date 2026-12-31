<?php
// حفظ الأدوار بكل صيغ تخزينها، وما يظهر في الرئيسية لكل عضو. بيانات وهمية فقط
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $db = db();
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$mk = function (string $jar, string $q, ?array $post = null) use ($base) { $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40]; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]; curl_setopt_array($c, $o); return $c; };
$web = function (string $jar, string $q, ?array $post = null) use ($mk) { $c = $mk($jar, $q, $post); curl_setopt($c, CURLOPT_COOKIEJAR, $jar); $b = (string)curl_exec($c); $GLOBALS['code'] = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c); return $b; };
$js = function (string $h) { return json_decode(substr($h, (int)strpos($h, '{')), true) ?: []; };
$tok = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$db->exec("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Iso', 1, 'approved', 'active', NOW())"); $wid = (int)$db->lastInsertId();
$who = function (string $k, array $p) use ($db, $web, $tok, $wid): array { $r = 'owner'; if ($p) { $db->prepare('INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, ?, ?)')->execute([$wid, $k, json_encode(array_merge($p, ['_v5']))]); $r = 'r' . $db->lastInsertId(); }
    $mail = $k . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute([$k, $mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $id = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, ?, 'active')")->execute([$wid, $id, $r]); $jar = tempnam(sys_get_temp_dir(), 'jar'); $web($jar, 'p=pref&lang=ar'); $web($jar, 'p=login', ['_csrf' => $tok($web($jar, 'p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']);
    return [$id, $jar, preg_match('/"csrf":"([^"]+)"/', $web($jar, 'p=prospects'), $m) ? $m[1] : '']; };
$sell = ['crm.view', 'crm.quotes', 'crm.reports', 'crm.capture', 'crm.brief', 'crm.export', 'crm.targets'];
$O = $who('Iso_boss', []); $A = $who('Iso_ann', $sell); $B = $who('Iso_bob', $sell); $V = $who('Iso_eye', array_merge($sell, ['crm.all'])); $M = $who('Iso_mov', ['crm.view', 'crm.assign']);
$is('everyone signed in', in_array('', [$O[2], $A[2], $B[2], $V[2], $M[2]], true), false);
$do = function (array $u, array $d, string $p = 'crm_leads') use ($web, $js) { return $js($web($u[1], 'p=' . $p, $d + ['_csrf' => $u[2]])); };
$lead = function (string $nm, ?int $o, array $x = []) use ($db, $wid): int { static $i = 0; $i++; $x += ['workspace_id' => $wid, 'name' => $nm, 'owner_id' => $o, 'source' => 'manual', 'stage' => 'new', 'phone' => '+9665' . (71000000 + $i)]; $db->prepare('INSERT INTO crm_leads (' . implode(',', array_keys($x)) . ') VALUES (' . rtrim(str_repeat('?,', count($x)), ',') . ')')->execute(array_values($x)); return (int)$db->lastInsertId(); };
$deal = function (int $l, ?int $o, string $st = 'open') use ($db, $wid): int { $db->prepare("INSERT INTO crm_deals (workspace_id, lead_id, owner_id, title, value, status, closed_at) VALUES (?, ?, ?, 'Deal', 100, ?, IF(? = 'open', NULL, NOW()))")->execute([$wid, $l, $o, $st, $st]); return (int)$db->lastInsertId(); };
$task = function (?int $l, ?int $u, string $t) use ($db, $wid): int { $db->prepare('INSERT INTO crm_tasks (workspace_id, lead_id, user_id, title, due_at) VALUES (?, ?, ?, ?, NOW() - INTERVAL 1 HOUR)')->execute([$wid, $l, $u, $t]); return (int)$db->lastInsertId(); };
$one = function (string $q) use ($db) { return $db->query($q)->fetchColumn(); };
$own = function (int $l) use ($one) { return (int)$one("SELECT owner_id FROM crm_leads WHERE id = $l"); };

$ctl = function (string $u, array $b) { $c = curl_init((getenv('ZERNIO_BASE') ?: 'http://127.0.0.1:8792') . $u); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer k1', 'Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode($b)]); return curl_exec($c); };
save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']);
foreach ([['ZzIG', 'acc_ig1', 'instagram'], ['ZzFB', 'acc_fb1', 'facebook']] as [$tx, $ac, $pf]) $ctl('/v1/posts', ['content' => $tx, 'scheduledFor' => gmdate('Y-m-d\TH:i:s\Z', time() + 90000), 'platforms' => [['platform' => $pf, 'accountId' => $ac]]]);
$all = all_permissions(); $eras = [
 'v1' => ['posts.view', 'posts.create', 'crm.view', 'crm.manage', 'ads.view', 'analytics.view', 'inbox.reply', 'gmb.view'], 'v1b' => ['team.manage', 'settings.manage', 'phone.view', 'whatsapp.view', 'ai.use', 'accounts.view'],
 'v2' => ['posts.view', 'crm.view', 'crm.manage', 'ads.view', '_v2'], 'v3' => ['posts.view', 'crm.view', 'crm.assign', 'ads.spend', '_v3'], 'v4' => ['crm.view', 'crm.manage', 'knowledge.manage', '_v4'], 'v5' => ['crm.view', 'crm.reveal', '_v5'], 'v5m' => ['crm.manage', 'crm.view', '_v5'], 'v5all' => array_merge($all, ['_v5']), 'v1gone' => ['posts.view', 'old.thing']];
$R = []; foreach ($eras as $k => $p) { $db->prepare('INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, ?, ?)')->execute([$wid, 'Era ' . $k, json_encode($p)]); $id = (int)$db->lastInsertId(); $R[$k] = [$id, array_values(array_intersect(perms_norm(json_encode($p)), $all))]; }
foreach (role_templates() as $x) $is('template permissions exist: ' . $x[0], array_values(array_diff($x[3], $all)), []);
// ما يرسله المحرر هو ما عرضه: الدور القديم يُحفظ دون أن يفقد صلاحية أو يكسبها
$h = $web($O[1], 'p=team'); preg_match('/ id="roles"[^>]*data-cfg="([^"]+)"/', $h, $m); $cfg = json_decode(html_entity_decode($m[1] ?? '', ENT_QUOTES), true) ?: ['roles' => []];
foreach ($cfg['roles'] as $r) foreach ($R as $k => [$id, $was]) if ($r['id'] === $id) { $web($O[1], 'p=team', ['_csrf' => $O[2], 'action' => 'role_save', 'pv' => '5', 'role_id' => $id, 'name' => $r['n'] . ' x', 'perms' => $r['p']]); $now = array_values(array_intersect(perms_norm((string)$one("SELECT permissions FROM workspace_roles WHERE id = $id")), $all)); $is("role $k saved", (string)$one("SELECT name FROM workspace_roles WHERE id = $id"), "Era $k x"); $is("role $k keeps exactly its permissions", [array_values(array_diff($was, $now)), array_values(array_diff($now, $was))], [[], []]); }
$is('every role was offered', count(array_intersect(array_column($cfg['roles'], 'id'), array_column($R, 0))), count($R));
// الرئيسية
$soon = date('Y-m-d H:i:s', time() + 60); $lead('ZzBob', $B[0], ['next_at' => $soon]); $lead('ZzLate', $B[0], ['next_at' => date('Y-m-d H:i:s', time() - 7200)]); $lead('ZzAnn', $A[0], ['next_at' => $soon]); $lead('ZzFree', null, ['next_at' => $soon]); save_setting('crm_free_mgr_' . $wid, '1');
$F = $who('D_fb', ['posts.view', 'accounts.view', 'analytics.view']); acc_perm_put($wid, $F[0], ['acc_fb1']); $P = $who('D_p', ['posts.view']); $N = $who('D_m', ['media.view']);
foreach (['owner' => [$O, ['ZzLate', 'ZzIG', 'ZzFB', 'IG one', 'FB one']], 'seller' => [$A, []], 'one account' => [$F, ['ZzFB', 'FB one']], 'posts only' => [$P, ['ZzIG', 'ZzFB']], 'media only' => [$N, []]] as $k => [$u, $want]) {
    $web($u[1], 'p=dashboard&ajax=fill'); $h = $web($u[1], 'p=dashboard'); $h = preg_replace('/<(script|style)\b.*?<\/\1>/s', '', substr($h, (int)strpos($h, '<main')));
    $is("home, $k", array_values(array_filter(['ZzBob', 'ZzLate', 'ZzFree', 'ZzIG', 'ZzFB', 'IG one', 'FB one'], function ($s) use ($h, $k) { return strpos($h, $s) !== false && !($k === 'owner' && in_array($s, ['ZzBob', 'ZzFree'], true)); })), $want); // قرب منتصف الليل قد يصير موعد المالك غدًا
    if ($k === 'media only') $is('no numbers strip without a number', strpos($h, 'data-w="kpis"'), false);
}
echo $bad ? "$bad of $n failed\n" : "OK roles and home: $n checks\n"; exit($bad ? 1 : 0);
