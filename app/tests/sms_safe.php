<?php
// طلب الإيقاف (STOP) يُحترم على القناتين، وإعدادات المكالمات لا تُكتب فوق تعديل زميل. يُشغّل من run.sh على قاعدة اختبار
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (['campaigns', 'ai', 'ai_jobs', 'messages', 'connectors'] as $f) if (is_file(__DIR__ . "/../$f.php")) require_once __DIR__ . "/../$f.php";
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE3'); $mock = getenv('ZERNIO_BASE'); $bad = 0; $n = 0;
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 700) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$ctl = function (array $a = []) use ($mock) { $c = curl_init($mock . '/ctl'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($a ?: new stdClass())]); return json_decode((string)curl_exec($c), true); };
$db = db(); $jar = []; $tok = [];
$req = function (int $w, string $q, ?array $post = null, bool $aj = false) use ($base, &$jar) {
    $jar[$w] = $jar[$w] ?? tempnam(sys_get_temp_dir(), 'jar'); $c = curl_init($base . '/index.php?' . $q);
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar[$w], CURLOPT_COOKIEJAR => $jar[$w], CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40];
    if ($aj) $o += [CURLOPT_HTTPHEADER => ['X-Requested-With: fetch', 'Accept: application/json']];
    if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)];
    curl_setopt_array($c, $o); return $c;
};
$run = function ($c) { return html_entity_decode((string)curl_exec($c), ENT_QUOTES); };
$both = function (array $l) { $mh = curl_multi_init(); foreach ($l as $c) curl_multi_add_handle($mh, $c); do { curl_multi_exec($mh, $on); curl_multi_select($mh, 0.2); } while ($on); return array_map(function ($c) { return html_entity_decode((string)curl_multi_getcontent($c), ENT_QUOTES); }, $l); };
$csrf = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Sms', 1, 'approved', 'active', NOW())")->execute(); $wid = (int)$db->lastInsertId();
foreach ([1, 2] as $w) { // موظفان بجلستين
    $mail = "smss$w." . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute(["Msg $w", $mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]);
    $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $db->lastInsertId()]);
    $run($req($w, 'p=pref&lang=ar')); $run($req($w, 'p=login', ['_csrf' => $csrf($run($req($w, 'p=login'))), 'email' => $mail, 'password' => 'Safe-pass-1']));
}
save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']);
$GLOBALS['__ws_override'] = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch();
foreach ([1, 2] as $w) $tok[$w] = $csrf($run($req($w, 'p=sms'))); $is('both signed in', $tok[1] !== '' && $tok[2] !== '', true);

$sent = function () use ($ctl): array { return array_values(array_map(function ($x) { return substr($x[0], 4); }, array_filter($ctl()['log'] ?? [], function ($x) { return strpos($x[0], 'sms ') === 0; }))); };
$go = function (string $to, string $from, string $text, array $x = []) use ($run, $req, &$tok) { return $run($req(1, 'p=sms', ['_csrf' => $tok[1], 'to' => $to, 'from' => $from, 'text' => $text, 'confirm' => '1'] + $x)); };
save_connector($db, $wid, 'sms_gate', ['user' => 'x', 'pass' => 'x'], []); $GLOBALS['conn_cache_drop'] = true;
$ctl(['opts' => [['phoneNumber' => '+966501110002', 'keyword' => 'STOP', 'optedOutAt' => '2026-12-01T00:00:00Z']], 'log' => []]);
smsgate_log($wid, 'in', '+966501110001', 'STOP', 'q1');
$go('+966501110001', '+14155550100', 'ZZ one'); $is('1 STOP to my phone also stops the paid number', $sent(), []);
$go('+966501110002', '+14155550100', 'ZZ two'); $is('1 STOP to the paid number stops it', $sent(), []);
$go('+966501110003', '+14155550100', 'ZZ three'); $is('1 others still receive', $sent(), ['+966501110003']);
$cnt = function (string $p) use ($db, $wid) { return (int)$db->query("SELECT COUNT(*) FROM sms_gate_messages WHERE workspace_id = $wid AND direction = 'out' AND phone = '$p'")->fetchColumn(); };
$h = $go('+966501110002', 'mine', 'ZZ mine'); $is('1 STOP to the paid number is checked before my phone sends', $cnt('+966501110002'), 0);
$is('2 and the page now offers the explicit confirmation', (bool)preg_match('/"opt":\[[^\]]*"966501110002"/', $h), true);
$go('+966501110002', 'mine', 'ZZ mine', ['opt_ok' => '1']); $is('2 which then sends', $cnt('+966501110002'), 1);
$j = json_decode($run($req(1, 'p=sms_mine', ['_csrf' => $tok[1], 'ajax' => '1', 'action' => 'send', 'to' => '+966501110001', 'text' => 'ZZ x'], true)), true); $is('2 the chat page asks too', [$j['ok'] ?? null, $j['ask'] ?? null], [false, true]);
$h = $run($req(1, 'p=sms')); $is('4 the page warns about numbers that wrote STOP to my phone', (bool)preg_match('/"opt":\[[^\]]*"966501110001"/', $h), true);
$ctl(['optErr' => 503, 'log' => []]); $go('+966501110004', '+14155550100', 'ZZ four'); $is('unreadable list: the paid number does not send', $sent(), []);
$go('+966501110004', 'mine', 'ZZ four'); $is('unreadable list: my phone asks first', $cnt('+966501110004'), 0);
$ctl(['optErr' => 403]); $go('+966501110005', 'mine', 'ZZ five'); $is('no phone service: my phone still works', $cnt('+966501110005'), 1);
$ctl(['optErr' => 0]); $csv = $run($req(1, 'p=sms&csv=1')); $is('3 the CSV has both lists', [strpos($csv, '+966501110001') !== false, strpos($csv, '+966501110002') !== false], [true, true]);
$ctl(['opts' => array_map(function ($i) { return ['phoneNumber' => '+1415' . (1000000 + $i)]; }, range(1, 5000))]); $csv = $run($req(1, 'p=sms&csv=1')); $is('3 a partial CSV is not given', strpos($csv, 'phone_number,') === false && strpos($csv, '<html') !== false, true); $ctl(['opts' => []]);
for ($i = 0; $i < 2; $i++) $run($req(1, 'p=sms', ['_csrf' => $tok[1], 'action' => 'tpl_save', 'name' => 'ZZ tpl', 'text' => 'hello'], true)); $L = function () use ($db, $wid) { $q = $db->query("SELECT value FROM settings WHERE name = 'sms_tpl_$wid'"); return json_decode((string)$q->fetchColumn(), true) ?: []; }; $is('5 two clicks save one template', count($L()), 1);
$run($req(1, 'p=sms', ['_csrf' => $tok[1], 'action' => 'tpl_del', 'id' => $L()[0]['id']], true)); $is('6 the log names the deleted template', $db->query("SELECT details FROM activity_log WHERE workspace_id = $wid AND action = 'sms.tpl_del'")->fetchColumn(), 'ZZ tpl');
// إعدادات المكالمات: نافذتان
$was = function (string $h): string { return preg_match('/name="was" value="([a-f0-9]+)"/', $h, $m) ? $m[1] : ''; };
$w1 = $was($run($req(1, 'p=calls&settings=1'))); $w2 = $was($run($req(2, 'p=calls&settings=1'))); $is('8 the form carries the values it was opened with', $w1 !== '' && $w1 === $w2, true);
$save = function (int $w, string $was, string $g) use ($run, $req, &$tok) { return $run($req($w, 'p=calls', ['_csrf' => $tok[$w], 'action' => 'settings', 'id' => 'num1', 'was' => $was, 'forward' => '', 'voicemail' => '1', 'greeting' => $g])); };
$save(2, $w2, 'ZZ new greeting'); $save(1, $w1, 'ZZ old greeting'); $is('8 an old window does not undo a teammate', $ctl()['voice']['voicemailGreeting'] ?? '', 'ZZ new greeting');
$save(1, $was($run($req(1, 'p=calls&settings=1'))), 'ZZ third'); $is('8 after reloading it saves', $ctl()['voice']['voicemailGreeting'] ?? '', 'ZZ third');
// الجلسة لا تتجمد أثناء الإرسال
$ctl(['gslow' => 1500]); $mh = curl_multi_init(); $c1 = $req(1, 'p=sms', ['_csrf' => $tok[1], 'to' => '+966501110009', 'from' => '+14155550100', 'text' => 'ZZ slow', 'confirm' => '1']); curl_multi_add_handle($mh, $c1); $t0 = microtime(true); do { curl_multi_exec($mh, $on); curl_multi_select($mh, 0.05); } while ($on && microtime(true) - $t0 < 0.6);
$t0 = microtime(true); $run($req(1, 'p=pref&lang=ar')); $dt = microtime(true) - $t0; do { curl_multi_exec($mh, $on); curl_multi_select($mh, 0.2); } while ($on); $ctl(['gslow' => 0]); echo 'other page while sending: ' . round($dt * 1000) . " ms\n";
// فتح نص المكالمة يُسجَّل مرة، والوقت بالعربية ص وم، ولا عملية في السجل بلا اسم
$tr = function () use ($db, $wid) { return (int)$db->query("SELECT COUNT(*) FROM activity_log WHERE workspace_id = $wid AND action = 'call.transcript'")->fetchColumn(); };
for ($i = 0; $i < 2; $i++) $h = $run($req(1, 'p=calls&id=call1')); $is('10 opening a transcript is logged once an hour', [strpos($h, 'ZZ hello') !== false, $tr()], [true, 1]);
$run($req(2, 'p=calls&id=call1')); $is('10 and for each member', $tr(), 2);
$is('dates use the interface language', [with_lang('ar', function () { return fmt_date('2026-08-05 20:03:00', 'h:i A'); }) !== with_lang('en', function () { return fmt_date('2026-08-05 20:03:00', 'h:i A'); }), preg_match('/[AP]M/', with_lang('ar', function () { return fmt_date('2026-08-05 20:03:00', 'd/m h:i A'); })), preg_match('/[AP]M$/', with_lang('en', function () { return fmt_date('2026-08-05 20:03:00', 'd/m h:i A'); }))], [true, 0, 1]);
$un = []; foreach (array_merge(glob(__DIR__ . '/../*.php'), glob(__DIR__ . '/../{modules,pages}/*.php', GLOB_BRACE)) as $f) if (preg_match_all("/log_activity\\('([a-z_.0-9]+[a-z0-9])'/", file_get_contents($f), $m)) foreach ($m[1] as $x) if (preg_match('/^(إجراء في|Action in)/u', act_label($x)['t'])) $un[$x] = 1; $is('every logged action has a name', array_keys($un), []);
foreach ($jar as $f) @unlink($f);
echo $bad ? "$bad failed of $n\n" : "OK sms and calls: $n checks\n"; exit($bad ? 1 : 0);
