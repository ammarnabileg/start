<?php
// عمليات الحملات والجماهير عند انقطاع رد المنصة أو بطئها. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $jar = tempnam(sys_get_temp_dir(), 'jar');
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 600) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$ctl = function (array $a) { $c = curl_init(getenv('ZERNIO_BASE') . '/ctl'); curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($a ?: new stdClass()), CURLOPT_RETURNTRANSFER => true]); return json_decode((string)curl_exec($c), true); };
$req = function (string $q, ?array $post = null) use ($base, $jar) { $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40]; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]; curl_setopt_array($c, $o); return $c; };
$web = function (string $q, ?array $post = null) use ($req) { return html_entity_decode((string)curl_exec($req($q, $post)), ENT_QUOTES); };
$tok = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) || preg_match('/"csrf":"([^"]+)"/', $h, $m) ? $m[1] : ''; };
$db = db(); $mail = 'adop' . getmypid() . '@test.invalid';
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Ops', ?, ?, 'user')")->execute([$mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Ops', ?, 'approved', 'active', NOW())")->execute([$uid]); $wid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $uid]);
$GLOBALS['__ws_override'] = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch(); save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']);
$camp = function (string $id, string $st = 'active', float $b = 10) { return ['id' => $id, 'name' => "ZZ $id", 'status' => $st, 'b' => $b]; };
$set = function (array $x) use ($ctl) { $A = $ctl([])['ads'] ?? []; $ctl(['ads' => $x + $A + ['camps' => [], 'auds' => [], 'cut' => []]]); }; $get = function () use ($ctl) { return $ctl([])['ads']; };
$set(['camps' => ['c1' => $camp('c1'), 'c2' => $camp('c2'), 'c3' => $camp('c3')]]);
$web('p=pref&lang=ar'); $web('p=login', ['_csrf' => $tok($web('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']);
$h = $web('p=ad_campaign&id=c1&pf=facebook'); $t = $tok($h); $is('campaign opens', strpos($h, 'ZZ c1') !== false && $t !== '', true);
$js = function (string $r) { $i = strpos($r, '{"ok"'); return $i === false ? ['raw' => mb_substr(strip_tags($r), 0, 300)] : (json_decode(substr($r, $i), true) ?: []); };
$one = function (array $a) use ($web, $js, $t) { return $js($web('p=ad_campaign&id=c1&pf=facebook', $a + ['_csrf' => $t, 'ajax' => 1, 'platform' => 'facebook'])); }; $many = function (array $a) use ($web, $js, $t) { return $js($web('p=ads', $a + ['_csrf' => $t, 'ajax' => 1])); };
// ad_campaign-02 و03
$set(['cut' => ['do504']]); $r = $one(['action' => 'campaign_status', 'to' => 'paused']); $is('02 cut is flagged unknown', [$r['ok'] ?? null, $r['unknown'] ?? null], [false, true]);
$r = $one(['action' => 'state']); $is('02 real status is read', [$r['state']['status'] ?? null, $r['state']['sets']['sc1']['status'] ?? null, $r['state']['ads']['ac1'] ?? null], ['paused', 'active', 'active']);
$set(['cut' => ['422']]); $r = $one(['action' => 'campaign_status', 'to' => 'paused']); $is('02 a refusal is not unknown', [$r['ok'] ?? null, isset($r['unknown'])], [false, false]);
$set(['cut' => ['do504']]); $r = $one(['action' => 'budget', 'amount' => '12', 'type' => 'daily', 'confirm_spend' => 1]); $q = $one(['action' => 'state']); $is('03 real budget is read', [$r['unknown'] ?? null, (float)($q['state']['budget']['amount'] ?? 0)], [true, 12.0]);
$r = $one(['action' => 'budget', 'amount' => '13', 'type' => 'daily', 'confirm_spend' => 1]); $is('03 the next change compares with it', [$r['ok'] ?? null, $r['need'] ?? null], [true, null]);
// ads-03
$bb = function (string $a, string $seen) use ($many) { return $many(['action' => 'bulk_budget', 'confirm_spend' => 1, 'items' => ["c2|facebook|$a|daily|$seen|daily"]]); };
$set(['cut' => ['do504']]); $r = $bb('11', '10'); $is('03 done although the reply was cut', [$r['ok'] ?? null, (float)$get()['camps']['c2']['b']], [true, 11.0]);
$set(['cut' => ['no504']]); $r = $bb('12', '11'); $is('03 not done: the real budget is shown', [$r['ok'] ?? null, strpos((string)($r['msg'] ?? ''), 'وميزانيتها الآن') !== false, strpos((string)($r['msg'] ?? ''), '11') !== false], [false, true, true]);
$r = $bb('12', '11'); $is('03 a repeat works', [$r['ok'] ?? null, (float)$get()['camps']['c2']['b']], [true, 12.0]);
// ads-01: صفحة أخرى أثناء الإيقاف الطارئ
$par = function (array $post, string $q = 'p=ads') use ($req, $t) { $a = $req($q, $post + ['_csrf' => $t, 'ajax' => 1]); $b = $req('p=account'); $mh = curl_multi_init(); curl_multi_add_handle($mh, $a); $t0 = microtime(true); $on = 1; $in = false; $tb = 0; do { curl_multi_exec($mh, $on); curl_multi_select($mh, 0.05); if (!$in && microtime(true) - $t0 > 0.6) { curl_multi_add_handle($mh, $b); $in = true; $on = 1; } while ($i = curl_multi_info_read($mh)) if ($i['handle'] === $b) $tb = microtime(true) - $t0; } while ($on); return [$tb, microtime(true) - $t0, (string)curl_multi_getcontent($a)]; };
$set(['camps' => ['c1' => $camp('c1'), 'c2' => $camp('c2'), 'c3' => $camp('c3')], 'slow' => 1800]);
foreach ([['stop_all', ['action' => 'stop_all', 'confirm_text' => 'STOP'], 'paused'], ['bulk_status', ['action' => 'bulk_status', 'to' => 'active', 'confirm_spend' => 1, 'ids' => ['c1|facebook', 'c2|facebook', 'c3|facebook']], 'active'], ['bulk_budget', ['action' => 'bulk_budget', 'confirm_spend' => 1, 'items' => ['c1|facebook|11|daily|10|daily', 'c2|facebook|11|daily|10|daily', 'c3|facebook|11|daily|10|daily']], 'active']] as [$nm, $p, $st]) {
    [$tb, $ta, $raw] = $par($p); $is("01 another page opens during $nm", [$tb > 0 && $tb < $ta - 0.5, $js($raw)['ok'] ?? $js($raw), array_unique(array_column($get()['camps'], 'status')) === [$st]], [true, true, true]);
}
$is('01 budgets saved', array_map('floatval', array_column($get()['camps'], 'b')), [11.0, 11.0, 11.0]); $set(['slow' => 0]); $h = $web('p=ad_builder'); $is('01 done list survives', strpos($h, 'c3|facebook') !== false, true);
$r = $many(['action' => 'bulk_status', 'to' => 'paused', 'ids' => ['nope|facebook', 'c1|facebook']]); $is('01 unknown campaign is still refused', [$r['ok'] ?? null, strpos((string)($r['msg'] ?? ''), 'غير متاحة لك') !== false, $get()['camps']['c1']['status']], [false, true, 'paused']);
// ad_campaign-05: غير موجودة غير «بلا أرقام»
$code = function (string $q) use ($req) { $c = $req($q); $h = (string)curl_exec($c); return [(int)curl_getinfo($c, CURLINFO_RESPONSE_CODE), $h]; };
$set(['camps' => ['c1' => $camp('c1'), 'cold' => $camp('cold') + ['old' => 1]], 'cut' => []]);
[$n, $h] = $code('p=ad_campaign&id=nonexist&pf=facebook&r=7'); $is('05 unknown campaign is 404', [$n, strpos($h, 'الحملة غير موجودة') !== false], [404, true]);
[$n, $h] = $code('p=ad_campaign&id=nonexist&pf=facebook&r=90'); $is('05 unknown campaign is 404 on 90 days', $n, 404);
[$n, $h] = $code('p=ad_campaign&id=cold&pf=facebook&r=7'); $is('05 a campaign without numbers is 200', [$n, strpos($h, 'لا أرقام لهذه الحملة') !== false, strpos($h, 'r=90') !== false], [200, true, true]);
[$n, $h] = $code('p=ad_campaign&id=c1&pf=facebook&r=7'); $is('04 chart library is not in the page', [$n, strpos($h, 'src="assets/vendor/echarts')], [200, false]);
// ads-02: أربعون حملة معًا، ومحاولة ثانية لما ازدحم أو انقطع
$c40 = []; for ($i = 1; $i <= 40; $i++) $c40["k$i"] = $camp("k$i"); $set(['camps' => $c40, 'slow' => 500, 'cut' => ['', '429', '', 'do504', '', '422']]); $t0 = microtime(true); $r = $many(['action' => 'stop_all', 'confirm_text' => 'STOP']); $el = microtime(true) - $t0;
$st = array_count_values(array_column($get()['camps'], 'status')); $is('02 all but the refused one are stopped', [$r['ok'] ?? null, $st['paused'] ?? 0, $st['active'] ?? 0, strpos((string)($r['msg'] ?? ''), '39') !== false], [false, 39, 1, true]); $is('02 faster than one by one', $el < 18, true); echo sprintf("stop 40 campaigns, 0.5 s each, with a 429 and a cut: %.1f s\n", $el);
$set(['camps' => $c40, 'slow' => 500, 'cut' => []]); $t0 = microtime(true); $r = $many(['action' => 'stop_all', 'confirm_text' => 'STOP']); echo sprintf("stop 40 campaigns, no errors: %.1f s\n", microtime(true) - $t0); $is('02 all stopped', [$r['ok'] ?? null, array_count_values(array_column($get()['camps'], 'status'))], [true, ['paused' => 40]]);
// ads-05: نتيجة لكل حملة
$set(['camps' => ['c1' => $camp('c1'), 'c2' => $camp('c2'), 'c3' => $camp('c3')], 'slow' => 0, 'cut' => []]); $web('p=ads&refresh=1'); $r = $many(['action' => 'bulk_status', 'to' => 'paused', 'ids' => ['c1|facebook', 'nope|facebook', 'c3|facebook']]);
$is('05 each campaign has its own result', [$r['res']['c1|facebook'] ?? null, ($r['res']['nope|facebook'] ?? '') !== '', $r['res']['c3|facebook'] ?? null], ['', true, '']);
// ads-04: توقيت الحساب
$is('04 only a different offset counts', ads_other_zones([['name' => 'A', 'timezoneName' => 'America/New_York'], ['name' => 'B', 'timezoneName' => 'Asia/Riyadh'], ['name' => 'C', 'timezoneName' => 'Asia/Kuwait'], ['name' => 'D'], ['name' => 'E', 'timezoneName' => 'bad']], 'Asia/Riyadh'), ['A' => 'America/New_York']);
$set(['tz' => 'America/New_York']); $h = $web('p=ads&refresh=1'); $is('04 note on the page', [strpos($h, 'id="ads-tz"') !== false, strpos($h, 'America/New_York') !== false], [true, true]); $set(['tz' => '']);
$h = $web('p=ads&refresh=1'); $is('04 no note when it is the same', strpos($h, 'id="ads-tz"'), false);
// ad_audiences
$sel = 'acc_ma1|act_1'; $aud = function (array $a) use ($web, $t, $sel) { return $web('p=ad_audiences&t=' . rawurlencode($sel), $a + ['_csrf' => $t, 't' => $sel]); }; $once = function () { return bin2hex(random_bytes(12)); };
$src = ['src' => ['id' => 'src', 'name' => 'ZZ src', 'type' => 'website', 'status' => 'ready']]; $l = $src; for ($i = 1; $i <= 5; $i++) $l["d$i"] = ['id' => "d$i", 'name' => "ZZdel $i", 'type' => 'website', 'status' => 'ready']; $set(['auds' => $l, 'cut' => ['', '422', '422', '422']]);
$h = $aud(['action' => 'delete_many', 'ids' => ['d1', 'd2', 'd3', 'd4', 'd5']]); $is('04 untried ones are named', [strpos($h, 'فلم نحاول حذف: «ZZdel 5»') !== false, array_keys($get()['auds'])], [true, ['src', 'd2', 'd3', 'd4', 'd5']]);
$set(['auds' => $src, 'cut' => ['', '422']]); $lk = ['action' => 'create', 'type' => 'lookalike', 'name' => 'ZZ look', 'source_audience' => 'src', 'country' => 'SA', 'ratio' => 1, 'three' => 1];
$h = $aud($lk + ['once' => $once()]); $nm = function () use ($get) { return array_values(array_diff(array_column($get()['auds'], 'name'), ['ZZ src'])); }; $is('05 form stays with the missing sizes', [$nm(), strpos($h, 'name="three_only" value="3,5"') !== false, strpos($h, '"name":"ZZ look"') !== false], [['ZZ look 1%'], true, true]);
$h = $aud($lk + ['once' => $once(), 'three_only' => '3,5']); $is('05 only the missing ones are created', [$nm(), strpos($h, 'three_only" value') !== false], [['ZZ look 1%', 'ZZ look 3%', 'ZZ look 5%'], false]);
$db->exec("INSERT INTO crm_leads (workspace_id, name, email, stage) SELECT $wid, 'ZZ', CONCAT('zz', a.i * 1000 + b.i * 100 + c.i * 10 + d.i, '@zz.invalid'), 'new' FROM (SELECT 0 i UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9 UNION SELECT 10) a, (SELECT 0 i UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) b, (SELECT 0 i UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) c, (SELECT 0 i UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9) d");
$set(['auds' => [], 'cut' => ['', '', '422'], 'sent' => 0]); $h = $aud(['action' => 'create', 'type' => 'customer_list', 'name' => 'ZZ people', 'from_crm' => 1, 'sync' => 1, 'consent' => 1, 'once' => $once()]); $s1 = $db->query("SELECT * FROM ad_aud_sync WHERE workspace_id = $wid")->fetch(PDO::FETCH_ASSOC) ?: [];
$kept = function () use ($db, $s1) { return (int)$db->query('SELECT COUNT(*) FROM ad_aud_people WHERE sync_id = ' . (int)($s1['id'] ?? 0))->fetchColumn(); }; $is('01 daily update is on after a partial upload', [strpos($h, 'فُعّل التحديث اليومي') !== false, $kept(), (int)$get()['sent']], [true, 10000, 10000]);
if ($s1) { $o = aud_sync_run(zernio_or_null(), $s1); $is('01 the rest goes in the next run', [$o, $kept(), (int)$get()['sent']], [[1000, 0], 11000, 11000]); }
// إغلاق الجلسة أثناء طلبات المنصة: ad_campaign-01 وad_audiences-02 وad_builder-06 وcompetitors-03
$set(['camps' => ['c1' => $camp('c1')], 'auds' => $src + ['d1' => ['id' => 'd1', 'name' => 'ZZ d1', 'type' => 'website', 'status' => 'ready'], 'd2' => ['id' => 'd2', 'name' => 'ZZ d2', 'type' => 'website', 'status' => 'ready']], 'cut' => [], 'slow' => 2000]);
$bid = ab_create($wid, ['platform' => 'meta', 'connId' => 'acc_ma1', 'adAccountId' => 'act_1', 'currency' => 'USD', 'campaign' => ['name' => 'ZZ build'], 'adSets' => [['name' => 'ZZ s', 'targeting' => ['countries' => ['SA']], 'ads' => [['name' => 'ZZ ad']]]]], 'ZZ build');
$cq = 'p=ad_campaign&id=c1&pf=facebook'; $aq = 'p=ad_audiences&t=' . rawurlencode($sel);
foreach (['campaign status' => [$cq, ['action' => 'campaign_status', 'to' => 'paused', 'platform' => 'facebook']], 'campaign budget' => [$cq, ['action' => 'budget', 'amount' => '12', 'type' => 'daily', 'confirm_spend' => 1, 'platform' => 'facebook']], 'audience delete' => [$aq, ['action' => 'delete_many', 'ids' => ['d1', 'd2'], 't' => $sel]], 'audience create' => [$aq, ['action' => 'create', 'type' => 'lookalike', 'name' => 'ZZ slow', 'source_audience' => 'src', 'country' => 'SA', 'ratio' => 1, 't' => $sel, 'once' => $once()]], 'reach' => ['p=ad_builder&id=' . $bid, ['action' => 'reach', 'id' => $bid, 'si' => 0]]] as $nm => [$q, $p]) {
    if ($nm === 'campaign budget') $web($cq); // الصفحة تعرض الميزانية الحالية أولًا
    [$tb, $ta, $raw] = $par($p, $q); $is("session: another page opens during $nm", [$ta > 1.9, $tb > 0 && $tb < $ta - 0.8], [true, true]); if (getenv('DBG')) echo $nm, ' ', round($tb, 2), ' ', round($ta, 2), ' ', mb_substr(strip_tags($raw), 0, 150), "\n";
}
$is('session: the slow work was really done', [$get()['camps']['c1']['status'], (float)$get()['camps']['c1']['b'], in_array('ZZ slow 1%', array_column($get()['auds'], 'name'), true) || in_array('ZZ slow', array_column($get()['auds'], 'name'), true)], ['paused', 12.0, true]);
$set(['slow' => 0]); $is('session: still signed in with its flash', strpos($web($aq), 'ZZ slow') !== false, true);
// موقع خارجي بطيء على نسخة من الموقع تقبل العناوين المحلية
$dir = sys_get_temp_dir() . '/slow' . getmypid(); mkdir($dir); file_put_contents("$dir/r.php", '<?php usleep(700000); header("Content-Type: text/html; charset=utf-8"); echo "<html><head><title>ZZ slow site</title></head><body><h1>ZZ</h1><p>" . str_repeat("zz text ", 80) . "</p></body></html>";');
$srv = []; foreach ([['127.0.0.1:8798', ['-t', $dir, "$dir/r.php"], []], ['127.0.0.1:8797', ['-t', dirname(__DIR__, 2)], ['UI_FIXTURES' => '1']]] as [$ad, $ar, $ev]) $srv[] = proc_open(array_merge([PHP_BINARY, '-S', $ad], $ar), [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp, null, $ev + ['PHP_CLI_SERVER_WORKERS' => '4'] + getenv()); usleep(500000);
$base0 = $base; $req = function (string $q, ?array $post = null) use ($jar) { $c = curl_init('http://127.0.0.1:8797/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_TIMEOUT => 60]; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]; curl_setopt_array($c, $o); return $c; };
$par2 = function (array $post, string $q) use ($req, $t) { $a = $req($q, $post + ['_csrf' => $t, 'ajax' => 1]); $b = $req('p=account'); $mh = curl_multi_init(); curl_multi_add_handle($mh, $a); $t0 = microtime(true); $on = 1; $in = false; $tb = 0; do { curl_multi_exec($mh, $on); curl_multi_select($mh, 0.05); if (!$in && microtime(true) - $t0 > 0.6) { curl_multi_add_handle($mh, $b); $in = true; $on = 1; } while ($i = curl_multi_info_read($mh)) if ($i['handle'] === $b) $tb = microtime(true) - $t0; } while ($on); return [$tb, microtime(true) - $t0, (string)curl_multi_getcontent($a)]; };
$cid = 0; foreach (['add', 'check', 'site_check', 'seo_crawl'] as $nm) {
    [$tb, $ta, $raw] = $par2(['action' => $nm, 'id' => $cid, 'name' => 'ZZ slowco', 'url' => 'http://127.0.0.1:8798/'], 'p=competitors'); if (!$cid) $cid = (int)$db->query("SELECT id FROM competitors WHERE workspace_id = $wid AND name = 'ZZ slowco'")->fetchColumn();
    $is("session: another page opens during competitor $nm", [$ta > 1.2, $tb > 0 && $tb < $ta - 0.5], [true, true]);
}
$is('session: the site was read', (int)$db->query("SELECT last_ok FROM competitors WHERE id = $cid")->fetchColumn(), 1);
foreach ($srv as $x) proc_terminate($x); unlink("$dir/r.php"); rmdir($dir);
$ctl(['ads' => null]); echo $bad ? "adops: $bad failed of $n\n" : "OK ad operations: $n checks\n"; exit($bad ? 1 : 0);
