<?php
// أرقام الإعلانات حسب حسابات كل عضو (البطاقة والأداة)، ومسار حفظ التقرير المجاني من الحفظ إلى النقل. بيانات وهمية فقط
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $db = db();
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$mk = function (string $jar, string $q, ?array $post = null) use ($base) { $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40]; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]; curl_setopt_array($c, $o); return $c; };
$web = function (string $jar, string $q, ?array $post = null) use ($mk) { $c = $mk($jar, $q, $post); curl_setopt($c, CURLOPT_COOKIEJAR, $jar); $b = (string)curl_exec($c); $GLOBALS['code'] = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c); return $b; };
$tok = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$db->exec("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Adr', 1, 'approved', 'active', NOW())"); $wid = (int)$db->lastInsertId();
$who = function (string $k, array $p) use ($db, $web, $tok, $wid): array { $r = 'owner'; if ($p) { $db->prepare('INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, ?, ?)')->execute([$wid, $k, json_encode(array_merge($p, ['_v5']))]); $r = 'r' . $db->lastInsertId(); }
    $mail = $k . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute([$k, $mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $id = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, ?, 'active')")->execute([$wid, $id, $r]); $jar = tempnam(sys_get_temp_dir(), 'jar'); $web($jar, 'p=pref&lang=ar'); $web($jar, 'p=login', ['_csrf' => $tok($web($jar, 'p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']);
    return [$id, $jar, preg_match('/"csrf":"([^"]+)"/', $web($jar, 'p=prospects'), $m) ? $m[1] : '']; };
$ctl = function (array $b) { $c = curl_init((getenv('ZERNIO_BASE') ?: 'http://127.0.0.1:8792') . '/ctl'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($b ?: new stdClass())]); return json_decode((string)curl_exec($c), true); };
$has = function (string $h, string $x): bool { return strpos($h, $x) !== false; };
$one = function (string $q) use ($db) { return $db->query($q)->fetchColumn(); };
save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']); $was = $ctl([])['ads'] ?? null;
$ctl(['ads' => ['camps' => ['c1' => ['id' => 'c1', 'name' => 'CampOther', 'status' => 'rejected', 'b' => 5, 'ac' => 'act_9', 'm' => ['spend' => 700]], 'c2' => ['id' => 'c2', 'name' => 'CampMine', 'status' => 'rejected', 'b' => 5, 'ac' => 'act_1', 'm' => ['spend' => 33]]], 'auds' => []]]);
$O = $who('Adr_boss', []); $T = $who('Adr_lim', ['ads.view', 'accounts.view', 'posts.view']); acc_perm_put($wid, $T[0], ['acc_fb1']);

/* ---------- البطاقة ---------- */
$card = function (array $u) use ($web, $has): array { $h = $web($u[1], 'p=dashboard&ajax=ads'); $x = preg_replace('/\s+/u', ' ', strip_tags($h)); return [$GLOBALS['code'], $has($h, 'CampOther'), $has($h, 'CampMine'), $has($x, '733'), $has($x, '33.00') && !$has($x, '733'), $has($x, 'آخر 7 أيام')]; };
$is('limited member: own accounts only', $card($T), [200, false, true, false, true, true]);
$is('owner: every account', $card($O), [200, true, true, true, false, true]);
$is('company total on the owner strip stays whole', $has(strip_tags($web($O[1], 'p=dashboard')), '733'), true);
$is('limited member after the owner', $card($T), [200, false, true, false, true, true]);
$is('ads page agrees', [$has($h = $web($T[1], 'p=ad_builder'), 'CampOther'), $has($h, 'CampMine')], [false, true]);
$web($T[1], 'p=ad_campaign&id=c1&pf=facebook'); $is('other account campaign page', $code, 404);

/* ---------- أداة المساعد الخارجي ---------- */
$tool = function (int $uid) use ($db, $wid, $base): array { $t = 'tst_' . bin2hex(random_bytes(16)); $db->prepare('INSERT INTO mcp_tokens (workspace_id, user_id, name, token_hash, scopes) VALUES (?, ?, ?, ?, ?)')->execute([$wid, $uid, 'T', hash('sha256', $t), 'admin']);
    $c = curl_init($base . '/index.php?p=mcp'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'ad_performance', 'arguments' => new stdClass()]]), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $t]]);
    $r = (string)curl_exec($c); $j = json_decode((string)(json_decode($r, true)['result']['content'][0]['text'] ?? ''), true) ?: []; return [array_column($j['campaigns'] ?? [], 'name'), (float)($j['totals_by_currency']['USD']['spend'] ?? 0), strpos($r, 'CampOther') !== false]; };
$is('tool: limited member', $tool($T[0]), [['CampMine'], 33.0, false]);
$is('tool: owner', $tool($O[0]), [['CampOther', 'CampMine'], 733.0, true]);

/* ---------- تقرير المبيعات ونقل الميزانية ---------- */
$cp = function (string $i, string $n, string $ac, int $sp): array { return ['id' => $i, 'name' => $n, 'status' => 'active', 'b' => 100, 'ac' => $ac, 'm' => ['spend' => $sp]]; };
$ctl(['ads' => ['camps' => ['c1' => $cp('c1', 'CampOther', 'act_9', 700), 'c3' => $cp('c3', 'CampOtherWin', 'act_9', 60), 'c2' => $cp('c2', 'CampMine', 'act_1', 333)], 'auds' => []]]);
$db->prepare("INSERT INTO crm_leads (workspace_id, name, source, ad_campaign, stage, pipeline, deal_value, won_at, owner_id, phone) VALUES (?, 'Won', 'ads', 'c3', 'won', 'sales', 5000, NOW(), ?, '+966571999999')")->execute([$wid, $O[0]]);
$S = $who('Adr_spend', ['crm.view', 'crm.manage', 'crm.all', 'crm.reports', 'crm.export', 'ads.view', 'ads.spend', 'accounts.view']); acc_perm_put($wid, $S[0], ['acc_fb1']);
$bud = function () use ($ctl): array { $c = $ctl([])['ads']['camps']; return [$c['c1']['b'], $c['c3']['b'], $c['c2']['b']]; };
$q = 'p=crm_reports'; $sg = function (string $h): string { return preg_match('/name="sig" value="([^"]+)"/', $h, $m) ? $m[1] : ''; }; $atv = function (string $h): string { return preg_match('/name="at" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$ho = $web($O[1], $q); $is('report: owner sees all and has a plan', [$has($ho, 'CampOther'), $has($ho, 'CampMine'), $sg($ho) !== ''], [true, true, true]);
$h = $web($S[1], $q); $is('report: limited member after the owner', [$code, $has($h, 'CampOther'), $has($h, 'CampMine')], [200, false, true]);
$pst = function (array $u, array $d) use ($web, $q) { return $web($u[1], $q, $d + ['_csrf' => $u[2], 'confirm_spend' => '1']); };
$pst($S, ['action' => 'bshift', 'sig' => $sg($ho), 'pick' => ['c1', 'c3']]); $is('budget: limited member changes nothing', $bud(), [100, 100, 100]);
$dbg = $pst($O, ['action' => 'bshift', 'sig' => $sg($ho), 'pick' => ['c1', 'c3']]); $b1 = $bud(); $is('budget: owner still can', $b1[0] < 100 && $b1[1] > 100, true);
$ho = $web($O[1], $q); $at = $atv($ho); $h = $web($S[1], $q); $is('log: owner sees it, limited member does not', [$at !== '', $has($h, 'CampOther'), $atv($h)], [true, false, '']);
$pst($S, ['action' => 'bshift_undo', 'at' => $at]); $is('undo: refused for limited member', $bud(), $b1);
$pst($O, ['action' => 'bshift_undo', 'at' => $at]); $is('undo: owner', $bud()[0], 100);
$ctl(['ads' => $was]);

/* ---------- التقرير المجاني: حفظ، ثم شركة تنتظر، ثم تفعيل ونقل ---------- */
$G = ['v3' => 1, 'l' => 'ar', 'c' => 'SA', 'u' => 'https://ex.invalid', 'name' => 'RepOne', 'desc' => 'd', 'kw' => ['kwa'], 'svc' => ['svcA'], 'ms' => 900, 'socl' => [], 'adsl' => [], 'tech' => [], 'col' => ['#1b4dd8'], 'seo' => ['ok' => 1, 'all' => 2, 'top' => [['HTTPS', true, '']]], 'prof' => false, 'file' => false, 'mk' => gr_market('SA', []), 'cp' => [],
    'ag' => [['name' => 'TgtCo', 'domain' => 'tgt-zz.test', 'why' => '', 'oid' => '', 'ai' => 0]], 'ppl' => [0 => [['name' => 'Private P', 'title' => 'x', 'em' => true, 'ph' => true]]],
    'ai' => ['positioning' => 'Pos', 'about' => 'Abt', 'audience' => 'Aud', 'industry' => 'Ind', 'problem' => 'Prb', 'usp' => ['u1'], 'post' => 'pst', 'x' => 'xx', 'outreach' => 'out', 'week' => [['t1', 'post']], 'qa' => [['q', 'a']], 'ad' => ['titles' => ['tt'], 'head' => 'hd', 'text' => 'tx']]];
$mail = 'new' . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('New', ?, ?, 'user')")->execute([$mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $nu = (int)$db->lastInsertId();
$in = function () use ($web, $tok, $mail): string { $j = tempnam(sys_get_temp_dir(), 'jar'); $web($j, 'p=pref&lang=ar'); $web($j, 'p=login', ['_csrf' => $tok($web($j, 'p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']); return $j; };
$row = function () use ($db, $nu): ?array { $r = $db->query("SELECT workspace_id, data FROM grow_reports WHERE user_id = $nu")->fetch(PDO::FETCH_ASSOC); return $r ? [(int)$r['workspace_id'], strpos($r['data'], 'Private') !== false] : null; };
$form = 'name="save" value="1"'; gr_keep($nu, $G); $is('kept without people names', $row(), [0, false]); $j = $in();
$h = $web($j, 'p=grow'); $is('no company: shown, nothing to add to', [$code, $has($h, 'RepOne'), $has($h, $form)], [200, true, false]);
$h = $web($j, 'p=workspaces', ['_csrf' => $tok($web($j, 'p=workspaces&new=1')), 'action' => 'add', 'name' => 'NewCo', 'admin_name' => 'N', 'country' => 'SA', 'contact' => '+966500000000', 'email' => $mail, 'biz_type' => 'x']); $nw = (int)$one("SELECT id FROM workspaces WHERE created_by = $nu");
$is('company request keeps the report', [$row(), $has($h, 'تقريرك المجاني محفوظ')], [[$nw, false], true]);
$cnt = function () use ($one, $nw): array { return [(int)$one("SELECT COUNT(*) FROM kb_sections WHERE workspace_id = $nw") > 0, (int)$one("SELECT COUNT(*) FROM crm_companies WHERE workspace_id = $nw")]; };
$h = $web($j, 'p=grow'); $web($j, 'p=grow', ['_csrf' => $tok($h), 'save' => '1', 'kb' => '1', 'cos' => '1']); $is('nothing added before activation', [$has($h, $form), $cnt(), $row()], [false, [false, 0], [$nw, false]]);
$db->exec("UPDATE workspaces SET approval_status = 'approved', sub_status = 'active', reviewed_at = NOW() WHERE id = $nw"); $j = $in();
$is('home reminds the owner', $has($web($j, 'p=dashboard'), 'تقريرك المجاني جاهز'), true);
$is('another member sees no report', $has($web($T[1], 'p=grow'), 'RepOne'), false);
$h = $web($j, 'p=grow'); $is('ready to add', $has($h, $form), true); $web($j, 'p=grow', ['_csrf' => $tok($h), 'save' => '1', 'kb' => '1', 'cos' => '1']); $is('added and no longer stored', [$cnt(), $row()], [[true, 1], null]);
$web($j, 'p=grow'); $is('not stored again, reminder gone', [$row(), $has($web($j, 'p=dashboard'), 'تقريرك المجاني جاهز')], [null, false]);
echo $bad ? "$bad failed of $n\n" : "OK: $n ads and report checks\n"; exit($bad ? 1 : 0);
