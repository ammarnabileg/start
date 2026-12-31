<?php
// مستقبِلات الإشعارات: عزل الشركات، ومنع التكرار، والبيانات غير الصالحة. يُشغّل من run.sh على قاعدة اختبار
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (['ai', 'connectors', 'ai_jobs'] as $q) require_once __DIR__ . "/../$q.php";
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $db = db(); $pid = getmypid();
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 400) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$req = function (string $q, string $body, array $h = [], string $jar = '') use ($base) { $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]; if ($jar !== '') $o += [CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar]; if ($body !== '') $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body]; if ($h) $o[CURLOPT_HTTPHEADER] = $h; curl_setopt_array($c, $o); return $c; };
$go = function ($c) { $b = (string)curl_exec($c); return [curl_getinfo($c, CURLINFO_RESPONSE_CODE), $b]; };
$set = function (string $k) use ($db): string { $q = $db->prepare('SELECT value FROM settings WHERE name = ?'); $q->execute([$k]); return (string)$q->fetchColumn(); };
if (!(int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn()) $db->exec("INSERT INTO users (name, email, password_hash, role) VALUES ('Hk first', 'hkfirst@test.invalid', 'x', 'user')");
$mk = function (string $name) use ($db): int { $db->exec("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) SELECT '$name', id, 'approved', 'active', NOW() FROM users ORDER BY id LIMIT 1"); return (int)$db->lastInsertId(); };
$a = $mk('Hk A'); $b = $mk('Hk B');
foreach ([$a, $b] as $w) $db->exec("REPLACE INTO crm_prefs (workspace_id, hook_token) VALUES ($w, 'tok$w')");
$people = function (array $l): string { return json_encode(['people' => array_map(function ($x) { return ['id' => $x[0], 'phone_numbers' => [['sanitized_number' => $x[1], 'raw_number' => $x[1]]]]; }, $l)]); };

// 02 كشف شركة لا يكتب فيه رمز شركة أخرى
save_setting(crm_hold_key('zzp1', $a), json_encode(['pid' => 'zzp1', 'name' => 'ZZ', 'phone' => '', 'pending' => 1]));
$go($req("p=crm_hook&w=$b&t=tok$b", $people([['zzp1', '+966501110001']]))); $is('02 another company cannot fill the reveal', json_decode($set(crm_hold_key('zzp1', $a)), true)['phone'], '');
$go($req("p=crm_hook&w=$a&t=tok$a", $people([['zzp1', '+966501110001']]))); $h = json_decode($set(crm_hold_key('zzp1', $a)), true); $is('02 its own company does', [$h['phone'], $h['pending']], ['+966501110001', 0]);

// البحث برابط لينكدإن: كل شركة ترى كشفها هي
$in = function (int $w, callable $f) { return ai_as_workspace($w, $f); };
foreach ([[$a, 'A phone'], [$b, 'B phone']] as [$w, $v]) { $db->prepare('INSERT INTO crm_reveals (workspace_id, user_id, person_ext_id) VALUES (?, NULL, ?)')->execute([$w, 'zzli']); save_setting(crm_hold_key('zzli', $w), json_encode(['pid' => 'zzli', 'linkedin' => 'https://www.linkedin.com/in/zz-person', 'phone' => $v])); }
$pk = function (int $w) use ($in) { return $in($w, function () { return crm_hold_by_slug('zz-person')['phone'] ?? ''; }); }; $c0 = $mk('Hk C'); $is('02 lookup by link stays in the company', [$pk($a), $pk($b), $pk($c0)], ['A phone', 'B phone', '']);

// 12 رقم غير صالح لا يوقف الدفعة
$lead = function (int $w, string $ext, ?string $ph = null) use ($db): int { $db->prepare("INSERT INTO crm_leads (workspace_id, name, source, stage, ext_id, phone, phone_pending) VALUES (?, 'ZZ', 'reveal', 'new', ?, ?, 1)")->execute([$w, $ext, $ph]); return (int)$db->lastInsertId(); };
$x = $lead($a, 'zzbad'); $y = $lead($a, 'zzgood'); $ph = function (int $id) use ($db) { return $db->query("SELECT phone FROM crm_leads WHERE id = $id")->fetchColumn(); };
$r = $go($req("p=crm_hook&w=$a&t=tok$a", $people([['zzbad', '+' . str_repeat('9', 40)], ['zzgood', '+966501110002']]))); $is('12 long number skipped, the rest saved', [$r[0], $ph($x), $ph($y)], [200, null, '+966501110002']);
// 13 إعادة التسليم لا تكرر الملاحظة
$z = $lead($a, 'zzdup'); for ($i = 0; $i < 3; $i++) $go($req("p=crm_hook&w=$a&t=tok$a", $people([['zzdup', '+966501110002']]))); $is('13 one duplicate note', (int)$db->query("SELECT COUNT(*) FROM crm_acts WHERE lead_id = $z AND kind = 'note'")->fetchColumn(), 1);

// الرسائل النصية
$db->prepare("INSERT INTO connectors (workspace_id, provider, credentials, settings, info, label, checked_at) VALUES (?, 'sms_gate', ?, ?, '{}', 'ZZ', NOW())")->execute([$a, encrypt_secret(json_encode(['user' => 'x', 'pass' => 'x'])), json_encode(['hook_token' => 'smstok'])]);
$sms = function (string $from, string $text, string $id, int $at, $sim = 1) use ($req, $go, $a) { return $go($req("p=smsgate_hook&w=$a&t=smstok", json_encode(['event' => 'sms:received', 'payload' => ['messageId' => $id, 'sender' => $from, 'message' => $text, 'simNumber' => $sim, 'receivedAt' => date('c', $at)]])))[0]; };
$t = time() - 7200; $c = [$sms('+966501110003', 'STOP', 'zs1', $t + 3600), $sms('+966501110003', 'START', 'zs2', $t)];
$is('01 the later STOP wins although it came first', [$c, smsgate_opted_out($a, '+966501110003')], [[200, 200], true]);
$sms('+966501110004', 'START', 'zs3', $t + 3600); $sms('+966501110004', 'STOP', 'zs4', $t); $is('01 and the later START wins', smsgate_opted_out($a, '+966501110004'), false);
$is('11 a wrong SIM number does not lose the message', [$sms('+966501110005', 'hi', 'zs5', $t, 999), $sms('+966501110005', 'hi', 'zs6', $t, -1), (int)$db->query("SELECT COUNT(*) FROM sms_gate_messages WHERE workspace_id = $a AND ext_id IN ('zs5','zs6') AND sim IS NULL")->fetchColumn()], [200, 200, 2]);

// 21 و22 و57
$j = json_encode(['event' => 'sms:received', 'payload' => ['sender' => '+966501110006', 'message' => 'no id', 'receivedAt' => date('c', $t)]]); for ($i = 0; $i < 2; $i++) $go($req("p=smsgate_hook&w=$a&t=smstok", $j)); $go($req("p=smsgate_hook&w=$a&t=smstok", json_encode(['event' => 'sms:received', 'payload' => ['sender' => ['x'], 'message' => ['y'], 'messageId' => 'zs9']])));
$is('21/57 a message with no id is saved once, arrays are ignored', [(int)$db->query("SELECT COUNT(*) FROM sms_gate_messages WHERE workspace_id = $a AND phone = '+966501110006'")->fetchColumn(), (int)$db->query("SELECT COUNT(*) FROM sms_gate_messages WHERE workspace_id = $a AND ext_id = 'zs9'")->fetchColumn()], [1, 0]);
smsgate_log($a, 'out', '+966501110007', 'x', 'zo1', 'pending'); foreach (['failed', 'delivered'] as $e) $go($req("p=smsgate_hook&w=$a&t=smstok", json_encode(['event' => "sms:$e", 'payload' => ['messageId' => 'zo1', 'reason' => 'NO_SERVICE']]))); $is('22 delivered clears the old error', $db->query("SELECT state, error FROM sms_gate_messages WHERE ext_id = 'zo1'")->fetch(PDO::FETCH_NUM), ['delivered', null]);
$m = $lead($a, '777'); $go($req("p=crm_hook&w=$a&t=tok$a", json_encode([['id' => 777, 'phone_numbers' => [['sanitized_number' => '+966501110008']]]]))); $is('60 a numeric id works', $ph($m), '+966501110008');

// 24 و25 و33 و56
$sms('+966501110009', 'newest', 'zt1', $t + 3600); $sms('+966501110009', 'older', 'zt2', $t); $th = array_values(array_filter(smsgate_threads($a), function ($r) { return $r['phone'] === '+966501110009'; })); $is('25 the thread shows the newest by time', [$th[0]['body'] ?? '', array_column(smsgate_thread($a, '+966501110009'), 'body')], ['newest', ['older', 'newest']]);
$sms('+966501110010', str_repeat('ط', 3000), 'zt3', $t); $is('24 a long message is not cut', (int)$db->query("SELECT CHAR_LENGTH(body) FROM sms_gate_messages WHERE workspace_id = $a AND ext_id = 'zt3'")->fetchColumn(), 3000);
$is('33 oversized body refused', $go($req("p=zernio_hook&w=$a&k=x", str_repeat('x', 2200000)))[0], 413);
$hd = function (string $q) use ($base): bool { $c = curl_init($base . '/index.php?' . $q); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_POSTFIELDS => '{}']); return stripos((string)curl_exec($c), 'Set-Cookie: ZSESS') !== false; };
$c1 = $lead($a, 'zzfix'); foreach (['+966501110021', '+966501110022', '+966501110022'] as $n1) $go($req("p=crm_hook&w=$a&t=tok$a", $people([['zzfix', $n1]]))); $is('61 a corrected number is added once, the first stays', [$ph($c1), json_decode((string)$db->query("SELECT phones FROM crm_leads WHERE id = $c1")->fetchColumn(), true)], ['+966501110021', ['+966501110022']]);
$is('67 plan name', with_lang('en', function () { return [ws_plan_name('pro'), ws_plan_name('Custom X')]; }), ['Pro', 'Custom X']);
$is('56 system calls get no session', [$hd("p=crm_hook&w=$a&t=no"), $hd('p=zernio_hook&w=1'), $hd('p=wa_agent_hook'), $hd('p=login')], [false, false, false, true]);

// 04 أحداث متزامنة: لا يضيع أي معرّف
save_setting('ai_hook_' . $a, json_encode(['token' => 'ht', 'secret' => 'hs', 'on' => 1])); $ev = function (string $id) use ($req, $a) { $j = json_encode(['id' => $id, 'event' => 'message.received', 'message' => ['direction' => 'incoming', 'text' => 'hi', 'platform' => 'instagram', 'conversationId' => 'zc', 'sender' => ['name' => 'ZZ']]]); return $req("p=zernio_hook&w=$a&k=ht", $j, ['X-Zernio-Signature: ' . hash_hmac('sha256', $j, 'hs')]); };
$mh = curl_multi_init(); $hs = []; for ($i = 0; $i < 24; $i++) { $hs[] = $k = $ev("ze$i"); curl_multi_add_handle($mh, $k); } do { curl_multi_exec($mh, $run); curl_multi_select($mh, 0.2); } while ($run);
$is('04 all 24 ids kept', count(json_decode($set('ai_hook_seen_' . $a), true) ?: []), 24);
// 08 شركة موقوفة لا تصل إلى الرد الذكي
sleep(2); $sk = function () use ($set, $a) { return count(json_decode($set('ai_skip_' . $a), true) ?: []); }; $s0 = $sk(); $go($ev('zf1')); usleep(300000); $s1 = $sk(); $db->exec("UPDATE workspaces SET status = 'suspended' WHERE id = $a"); $r = $go($ev('zf2')); usleep(300000); $is('08 suspended company stops before the reply', [$s1 - $s0, $r[0], $sk() - $s1], [1, 200, 0]); $db->exec("UPDATE workspaces SET status = 'active' WHERE id = $a");

// 10 رسالة طويلة ومعرّف طويل
wa_agent_tables(); $wp = '96650' . str_pad((string)($pid % 10000000), 7, '0', STR_PAD_LEFT); $long = str_repeat('م', 70000); $mid = str_repeat('k', 120);
for ($i = 0; $i < 2; $i++) wa_agent_handle(['phone' => $wp, 'id' => $mid, 'text' => $long, 'audio' => null, 'name' => 'ZZ']);
$rw = $db->query("SELECT CHAR_LENGTH(msg_id) i, LENGTH(body) b FROM wa_agent_msgs WHERE phone = '$wp'")->fetchAll(PDO::FETCH_ASSOC); $is('10 saved once, cut to the column', [count($rw), (int)($rw[0]['i'] ?? 0), (int)($rw[0]['b'] ?? 0) > 50000], [1, 80, true]);
echo $bad ? "hooks: $bad of $n failed\n" : "hooks: $n OK\n"; exit($bad ? 1 : 0);
