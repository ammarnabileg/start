<?php
// الرسائل الدورية: لكل مستلم مرة واحدة، والمرفوض يُعاد وحده، وتعطل البريد لا يضيّع تذكير المتابعة. يُشغّل من run.sh على قاعدة اختبار
if (PHP_SAPI !== 'cli') exit;
$_SERVER['HTTP_HOST'] = 'localhost'; require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (['ai', 'ai_kb', 'connectors', 'mailer', 'ai_jobs', 'campaigns'] as $q) if (is_file(__DIR__ . "/../$q.php")) require_once __DIR__ . "/../$q.php";
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$bad = 0; $n = 0; $box = (string)getenv('MOCK_SMTP'); $port = (int)getenv('SMTP_PORT');
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$mails = function () use ($box) { $l = array_values(array_filter(explode("\n", (string)@file_get_contents($box)))); file_put_contents($box, ''); $c = []; foreach ($l as $x) { $t = strstr($x, ' |', true); $c[$t] = ($c[$t] ?? 0) + 1; } ksort($c); return $c; };
$refuse = function (string $p) use ($box) { file_put_contents($box . '.bad', $p); };
$db = db(); $x = getmypid();
foreach (['smtp_host' => '127.0.0.1', 'smtp_port' => (string)$port, 'smtp_secure' => 'none', 'smtp_user' => '', 'smtp_from' => 'no-reply@test.invalid'] as $k => $v) save_setting($k, $v);
$ids = [];
foreach (['a', 'b', 'c'] as $u) { $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, 'x', 'user')")->execute(["User $u", "$u$x@test.invalid"]); $ids[$u] = (int)$db->lastInsertId(); }
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Cron', ?, 'approved', 'active', NOW())")->execute([$ids['a']]); $wid = (int)$db->lastInsertId();
foreach ($ids as $u => $id) $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $id]);
$as = function (callable $fn) use ($wid) { return ai_as_workspace($wid, $fn); };
$A = "a$x@test.invalid"; $B = "b$x@test.invalid"; $C = "c$x@test.invalid"; $mails();
// تقرير الشهر
$as(function () use ($is, $mails, $refuse, $wid, $A, $B, $C, $x) {
    $fresh = fn() => setting_json_edit('mail_once_' . $wid, fn($m) => []);
    $refuse("b$x");
    $k = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m'); $go = function () use ($wid) { return crm_monthly_report(); };
    $early = (int)(new DateTime('now', new DateTimeZone(site_timezone())))->format('j') === 1 && (int)(new DateTime('now', new DateTimeZone(site_timezone())))->format('G') < 8;
    if (!$early) {
        $go(); $is('monthly: accepted ones got it', $mails(), [$A => 1, $C => 1]); $is('monthly: not closed while one is refused', setting('crm_monthly_' . $wid, ''), '');
        $refuse(''); $go(); $is('monthly: only the refused one again', $mails(), [$B => 1]); $is('monthly: closed', setting('crm_monthly_' . $wid, ''), $k);
        save_setting('crm_monthly_' . $wid, ''); $go(); $is('monthly: killed before closing, nobody twice', $mails(), []);
    }
    // توقف العملية بين التسجيل والإرسال
    $fresh(); $c = 0; $sent = 0; setting_json_edit('mail_once_' . $wid, function ($m) use ($A) { $m[substr(sha1('j|' . $A), 0, 20)] = [0, time()]; return $m; });
    $is('killed while sending: not sent again', [mail_once($wid, 'j', $A, function () use (&$c) { $c++; }, $sent), $c], [true, 0]);
    // خمس محاولات ثم يتوقف
    $c = 0; $r = []; for ($i = 0; $i < 7; $i++) $r[] = mail_once($wid, 'k', $A, function () use (&$c) { $c++; throw new RuntimeException('no'); }, $sent); $is('five tries at most', [$c, $r], [5, [false, false, false, false, true, true, true]]);
});
// تذكير المتابعة: زيارة الصفحة لا تلغي البريد، والتعطل يؤجله
$db->prepare("INSERT INTO crm_leads (workspace_id, name, owner_id, next_at, stage, source) VALUES (?, 'Lead one', ?, NOW() - INTERVAL 1 HOUR, 'new', 'manual')")->execute([$wid, $ids['a']]); $lead = (int)$db->lastInsertId(); $mails();
$bell = function () use ($db, $lead) { return (int)$db->query("SELECT COUNT(*) FROM crm_notifs WHERE lead_id = $lead")->fetchColumn(); };
$tick = function (bool $m) use ($as) { return $as(fn() => crm_followup_tick($m)); };
$tick(false); $is('page visit: bell only', [$bell(), $mails()], [1, []]);
$refuse('*'); $tick(true); $is('mail down', [$bell(), $mails()], [1, []]);
$refuse(''); $tick(true); $is('mail back: sent once, no second bell', [$bell(), $mails()], [1, [$A => 1]]);
$tick(true); $is('not again', [$bell(), $mails()], [1, []]);
$db->exec("UPDATE crm_leads SET next_at = NOW() - INTERVAL 5 MINUTE WHERE id = $lead"); $tick(true); $is('new time: again', [$bell(), $mails()], [2, [$A => 1]]);
// تقرير الأداء: من رُفض يُعرف بالاسم
$refuse("b$x"); $as(function () use ($wid, $A, $B, $is) { try { [$ok, $f] = rp_send_report($wid, [$A, $B], 'last_week', 'en'); if ($ok) $is('report: refused list', [$f, $GLOBALS['rp_failed']], [1, [$B]]); } catch (Throwable $e) { $is('report', get_class($e), ''); } }); $mails(); $refuse('');
// الترجمة في التشغيل الدوري: تفعيل صريح فقط، وتتوقف فور الإغلاق
save_connector($db, $wid, 'openai', ['api_key' => 'k'], [], '', 't');
$as(function () use ($wid, $is, $db) {
    if (!ai_connection()) { $is('ai connection for the test', false, true); return; }
    save_setting('tnd_ai_' . $wid, '{"x":1}'); $GLOBALS['ai_bg'] = false; $is('page: earlier use counts as on', tnd_ai_on(), true);
    $GLOBALS['ai_bg'] = true; $is('background: no explicit switch = off', tnd_ai_on(), false);
    save_setting('tnd_ai_on_' . $wid, '1'); $is('background: on', tnd_ai_on(), true);
    $db->prepare('UPDATE settings SET value = \'0\' WHERE name = ?')->execute(['tnd_ai_on_' . $wid]); $is('switched off elsewhere during the run', tnd_ai_on(), false); $GLOBALS['ai_bg'] = false;
});
// الكرون: الرمز في الترويسة، والتكملة لا تعيد بقية المهام
$tok = rp_cron_token(); $get = function (string $q, array $h = []) { $c = curl_init(getenv('TEST_BASE2') . '/index.php?p=cron' . $q); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60]); $b = (string)curl_exec($c); return [curl_getinfo($c, CURLINFO_RESPONSE_CODE), $b]; };
$is('no token', $get('&only=cplan')[0], 403); $is('wrong header', $get('&only=cplan', ['X-Cron-Token: ' . str_repeat('0', 40)])[0], 403);
save_setting('cron_last_run', 'mark'); [$code, $b] = $get('&wait=1&only=cplan', ['X-Cron-Token: ' . $tok]);
$is('continuation runs plans alone', [$code, strpos($b, 'ok') === 0, strpos($b, 'ws ' . $wid . ':') !== false, $db->query("SELECT value FROM settings WHERE name = 'cron_last_run'")->fetchColumn()], [200, true, false, 'mark']);
$db->exec("DELETE FROM connectors WHERE workspace_id = $wid"); save_setting('smtp_host', '');
echo ($bad ? "$bad failed of $n\n" : "OK cron: $n checks\n"); exit($bad ? 1 : 0);
