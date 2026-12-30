<?php
// عملاء الإعلانات: الرد الضائع، والقيمة غير الصالحة، والعملة، والصلاحيات، وإعادة الإضافة. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0;
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$ctl = function (array $a) { $c = curl_init(getenv('ZERNIO_BASE') . '/ctl'); curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($a), CURLOPT_RETURNTRANSFER => true]); return json_decode((string)curl_exec($c), true); };
$db = db(); $db->exec("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) SELECT 'AdLeads', id, 'approved', 'active', NOW() FROM users ORDER BY id LIMIT 1"); $wid = (int)$db->lastInsertId();
$GLOBALS['__ws_override'] = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch();
save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']);
$mk = function (string $tag, array $perms) use ($db, $wid, $base) { // مستخدم بدوره وجلسته
    $mail = "al$tag" . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute([$tag, $mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId(); $role = 'owner';
    if ($perms) { $db->prepare('INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, ?, ?)')->execute([$wid, $tag, json_encode($perms)]); $role = 'r' . $db->lastInsertId(); }
    $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, ?, 'active')")->execute([$wid, $uid, $role]); $jar = tempnam(sys_get_temp_dir(), 'jar');
    $web = function (string $q, ?array $post = null) use ($base, $jar) { $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40]; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]; curl_setopt_array($c, $o); return html_entity_decode((string)curl_exec($c), ENT_QUOTES); };
    $tok = function (string $h) { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) || preg_match('/"csrf":"([^"]+)"/', $h, $m) ? $m[1] : ''; };
    $web('p=pref&lang=ar'); $web('p=login', ['_csrf' => $tok($web('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']); $h = $web('p=leads&full=1'); $t = $tok($h);
    return ['id' => $uid, 'html' => $h, 'web' => $web, 'do' => function (array $a) use ($web, $t) { $r = $web('p=leads', $a + ['_csrf' => $t]); $i = strpos($r, '{'); return $i === false ? [] : (json_decode(substr($r, $i), true) ?: []); }];
};
$iso = gmdate('Y-m-d\TH:i:s.000\Z', time() - 3600); $L = function (string $id, string $nm) use ($iso) { return ['id' => $id, 'formId' => 'f1', 'formName' => 'ZZ form', 'campaignId' => 'c1', 'createdTime' => $iso, 'fields' => ['full_name' => $nm, 'email' => "$id@zz.invalid", 'phone_number' => '+9665000009' . substr($id, -2), 'budget_q' => 'ZZSECRET']]; };
$ctl(['leads' => [$L('zl01', 'ZZ One'), $L('zl02', 'ZZ Two')], 'camps' => [['platformCampaignId' => 'c1', 'campaignName' => 'ZZ camp', 'platform' => 'facebook', 'currency' => 'USD', 'status' => 'active', 'metrics' => ['spend' => 100]]]]);
$o = $mk('own', []); $is('leads are listed', [strpos($o['html'], 'ZZ One') !== false, strpos($o['html'], 'ZZSECRET') !== false, strpos($o['html'], 'ZZ camp') !== false], [true, true, true]);
$row = function (string $id) use ($db, $wid) { return $db->query("SELECT stage, deal_value, deal_cur, note FROM lead_meta WHERE workspace_id = $wid AND lead_id = '$id'")->fetch(PDO::FETCH_ASSOC) ?: null; };
$sv = function (array $u, string $rev, string $st, string $v = '', string $nt = '', string $id = 'zl01') { return $u['do'](['action' => 'lead_save', 'lead_id' => $id, 'rev' => $rev, 'stage' => $st, 'value' => $v, 'note' => $nt]); };
// 09: الفشل لا يمسح القائمة
$cnt = function () use ($db, $wid) { return (int)$db->query("SELECT COUNT(*) FROM crm_leads WHERE workspace_id = $wid AND ext_id LIKE 'ad:zl%'")->fetchColumn(); };
$db->exec("CREATE TRIGGER zz_block BEFORE INSERT ON crm_leads FOR EACH ROW BEGIN IF NEW.workspace_id = $wid THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'zz'; END IF; END");
$r = $o['do'](['action' => 'import']); $db->exec('DROP TRIGGER zz_block'); $is('09 failure is reported', [$r['ok'] ?? null, $cnt()], [false, 0]);
$r = $o['do'](['action' => 'import']); $is('09 retry adds them', [$r['ok'] ?? null, $r['n'] ?? null, $cnt()], [true, 2, 2]); $r = $o['do'](['action' => 'import']); $is('09 nothing left after success', [$r['ok'] ?? null, $r['n'] ?? null], [true, 0]);
// 01: الرد الضائع
$r = $sv($o, '0', 'contacted', '', 'first'); $rev = (string)($r['rev'] ?? ''); $is('saved', $r['ok'] ?? null, true); $r = $sv($o, '0', 'contacted', '', 'first'); $is('01 same request again is not a conflict', [$r['ok'] ?? null, $r['rev'] ?? null], [true, $rev]);
$r = $sv($o, '0', 'contacted', '', 'other'); $is('01 a real conflict stays', [$r['conflict'] ?? null, $row('zl01')['note']], [true, 'first']);
// 04 و05: القيمة والعملة
$r = $sv($o, $rev, 'converted', '375', 'first'); $rev = (string)($r['rev'] ?? ''); $is('05 campaign currency when the company has none', [$r['cur'] ?? null, $row('zl01')['deal_cur']], ['USD', 'USD']);
foreach (['qualified', 'converted'] as $st) { $r = $sv($o, $rev, $st, 'abc', 'first'); $is("04 invalid value refused ($st)", [$r['ok'] ?? null, $r['field'] ?? null, (float)$row('zl01')['deal_value'], $row('zl01')['stage']], [false, 'value', 375.0, 'converted']); }
$h = $o['web']('p=leads&full=1&refresh=1'); $is('05 same currency gives a return', strpos($h, '3.8×') !== false, true);
save_setting("crm_currency_$wid", 'SAR'); $r = $sv($o, '0', 'converted', '1,250.50', '', 'zl02'); $is('05 company currency is stored', [$r['cur'] ?? null, $row('zl02')['deal_cur'], (float)$row('zl02')['deal_value']], ['SAR', 'SAR', 1250.5]);
$h = $o['web']('p=leads&full=1&refresh=1'); $is('05 no return across currencies', [strpos($h, '×</span>') === false, strpos($h, 'عملة الصفقات غير عملة الصرف') !== false], [true, true]);
$r = $sv($o, $rev, 'converted', '375', 'note only'); $is('05 a note keeps the old currency', $row('zl01')['deal_cur'], 'USD');
$cl = $db->query("SELECT * FROM crm_leads WHERE workspace_id = $wid AND ext_id = 'ad:zl01'")->fetch(); $db->exec("UPDATE crm_leads SET deal_value = 900 WHERE id = {$cl['id']}"); crm_push_ad_stage(crm_lead((int)$cl['id'])); $is('05 a value from the customer list carries its currency', [(float)$row('zl01')['deal_value'], $row('zl01')['deal_cur']], [900.0, 'SAR']);
// 02 و10: الصلاحيات
$v = $mk('view', ['ads.view']); $is('02 no contact details', [strpos($v['html'], 'ld-row') !== false, strpos($v['html'], 'ZZ One'), strpos($v['html'], '@zz.invalid'), strpos($v['html'], '+9665000009'), strpos($v['html'], 'ZZSECRET'), strpos($v['html'], 'ZZ camp') !== false], [true, false, false, false, false, true]);
$db->exec("UPDATE crm_leads SET owner_id = {$o['id']} WHERE workspace_id = $wid AND ext_id = 'ad:zl01'"); $db->exec("UPDATE crm_leads SET owner_id = NULL WHERE workspace_id = $wid AND ext_id = 'ad:zl02'"); $rv = function (string $h, string $id) { return preg_match('/data-id="' . $id . '"[^>]*data-rev="(\w+)"/', $h, $m) ? $m[1] : ''; };
$sp = $mk('spend', ['ads.view', 'ads.spend']); $was = $row('zl01'); $r = $sv($sp, $rv($sp['html'], 'zl01'), 'lost'); $is("10 a colleague's lead is refused", [$r['ok'] ?? null, $row('zl01')], [false, $was]);
$r = $sv($sp, $rv($sp['html'], 'zl02'), 'qualified', '1250.5', '', 'zl02'); $is('10 an unassigned lead stays editable', [$r['ok'] ?? null, $row('zl02')['stage']], [true, 'qualified']);
$mg = $mk('mgr', ['ads.view', 'crm.view', 'crm.manage']); $r = $sv($mg, $rv($mg['html'], 'zl01'), 'qualified', '900', 'note only'); $is('10 a manager can edit it', $r['ok'] ?? null, true);
// 03: الهيكل لا ينتظر المنصات، والطلبات الأربعة معًا
$sess = function () use ($o) { return $o['web']('p=leads&full=1&refresh=1'); }; $clr = function () { foreach (glob(UPLOADS_DIR . '/cache/*/*.json') ?: [] as $f) @unlink($f); }; $db->exec("DELETE FROM mi_cache WHERE k LIKE 'ld30_{$wid}_%'");
$ctl(['adslow' => 700]); $clr(); $t0 = microtime(true); $h = $o['web']('p=leads'); $t1 = microtime(true) - $t0; $is('03 the frame shows without waiting', [$t1 < 0.7, strpos($h, 'assets/leads-load.js') !== false, strpos($h, 'ZZ One')], [true, true, false]);
$t2 = 9; for ($i = 0; $i < 3 && $t2 >= 2.1; $i++) { $clr(); $db->exec("DELETE FROM mi_cache WHERE k LIKE 'ld30_{$wid}_%'"); $t0 = microtime(true); $h = $o['web']('p=leads&full=1'); $t2 = microtime(true) - $t0; } /* أفضل ثلاث: الخادم الوهمي قد يضع طلبين على عامل واحد */ $is('03 fetched together', [$t2 < 2.5, strpos($h, 'ZZ One') !== false], [true, true]); echo sprintf("ad leads, 0.7 s per provider request: frame %.2f s, data %.2f s\n", $t1, $t2); $ctl(['adslow' => 0]);
// 06: لا بيانات شخصية لمن أُضيف من قبل، ولا في المخزن المؤقت
$o['do'](['action' => 'import']); $o['web']('p=leads&full=1'); $sf = ''; foreach (glob((session_save_path() ?: sys_get_temp_dir()) . '/sess_*') ?: [] as $f) $sf .= (string)@file_get_contents($f); $is('06 no contact details left in sessions', [$sf !== '', strpos($sf, 'zl01@zz.invalid')], [true, false]);
$c3 = $db->query("SELECT v FROM mi_cache WHERE k LIKE 'ld30_{$wid}_%' LIMIT 1")->fetchColumn(); $is('06 the 30 day copy has no names', [is_string($c3), strpos((string)@gzuncompress((string)$c3), 'ZZ One')], [true, false]);
// 07 و08
$h = $o['web']('p=leads&full=1'); $is('07 phone library with numbers, 08 search everywhere', [strpos($h, '<script src="assets/vendor/libphonenumber') !== false, strpos($h, 'id="ld-all"') !== false], [true, true]);
$is('07 not for someone without contact details', strpos($v['html'], '<script src="assets/vendor/libphonenumber'), false);
// 11: الدينار بثلاث منازل
save_setting("crm_currency_$wid", 'KWD'); $db->exec("DELETE FROM lead_meta WHERE workspace_id = $wid AND lead_id = 'zl02'"); $r = $sv($o, '0', 'converted', '1.255', '', 'zl02'); $is('11 dinar keeps three decimals', [$r['ok'] ?? null, $row('zl02')['deal_value'], $db->query("SELECT deal_value FROM crm_leads WHERE workspace_id = $wid AND ext_id = 'ad:zl02'")->fetchColumn()], [true, '1.255', '1.255']);
// ads-08: المرسل للمنصة لا يزيد عما كُتب، والدينار يظهر بثلاث منازل
foreach (['SAR' => ['10.129', 10.12], 'USD' => ['1.15', 1.15], 'KWD' => ['1.255', 1.25], 'BHD' => ['10.125', 10.12], 'OMR' => ['7.999', 7.99], 'JPY' => ['1000.9', 1000.0]] as $c => [$v, $w]) $is("ads-08 $c $v is never rounded up", ads_amount($v, $c), $w);
$up = 0; for ($i = 1; $i < 20000; $i++) foreach (['SAR', 'KWD', 'JPY'] as $c) { $v = sprintf('%.3f', $i * 0.037); $n = ads_amount($v, $c); if ($n !== null && ($n > (float)$v + 1e-9 || (float)$v - $n >= ($c === 'JPY' ? 1 : 0.01) + 1e-9)) $up++; } $is('ads-08 60,000 amounts: none above, none lower than one step', $up, 0);
$is('ads-08 shown amounts', [ads_money(10.125, 'KWD'), ads_money(10.5, 'SAR'), ads_money(1200, 'BHD'), ads_money(99.4, 'JPY')], ['10.125 KWD', '10.50 SAR', '1,200 BHD', '99 JPY']);
$is('ads-08 cap follows the value of the currency', [ads_amount('400000', 'KWD'), ads_amount('250000', 'KWD'), ads_amount('400000', 'SAR')], [null, 250000.0, 400000.0]);
$is('11 other currencies stay at two', [crm_num('1.255', 2), crm_num_out('1.255'), crm_num_out('1.500'), crm_num_out('100.000')], [1.26, '1.255', '1.5', '100']);
$ctl(['leads' => [], 'camps' => []]); echo $bad ? "adleads: $bad failed of $n\n" : "OK ad leads: $n checks\n"; exit($bad ? 1 : 0);
