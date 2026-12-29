<?php
// تقرير السوق بالبريد: متوقف افتراضيًا، مرة في الأسبوع، وبلا تكرار. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (['ai', 'ai_jobs', 'ai_kb'] as $f) if (is_file(__DIR__ . "/../$f.php")) require_once __DIR__ . "/../$f.php";
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $jar = tempnam(sys_get_temp_dir(), 'jar'); $db = db();
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 0, 500) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$web = function (string $q, ?array $post = null, bool $multi = false) use ($base, $jar) {
    $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60];
    if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $multi ? $post : http_build_query($post)];
    curl_setopt_array($c, $o); return (string)curl_exec($c);
};
$csrf = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : (preg_match('/name="csrf-token" content="([^"]+)"/', $h, $m) ? $m[1] : ''); };
$mail = 'mm' . getmypid() . '@test.invalid';
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Kb', ?, ?, 'user')")->execute([$mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId();
$mk = function () use ($db, $uid): int { $db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Kb', ?, 'approved', 'active', NOW())")->execute([$uid]); $w = (int)$db->lastInsertId(); $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$w, $uid]); return $w; };
$wid = $mk();
foreach (['a', 'b'] as $x) { $db->prepare("INSERT IGNORE INTO users (name, email, password_hash, role) VALUES (?, ?, '', 'user')")->execute([$x, "$x@test.invalid"]); $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) SELECT ?, id, 'viewer', 'active' FROM users WHERE email = ?")->execute([$wid, "$x@test.invalid"]); }
$web('p=pref&lang=ar'); $web('p=login', ['_csrf' => $csrf($web('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']); $h = $web('p=market_index'); $t = $csrf($h); $is('page opens', $t !== '' && strpos($h, 'id="mx"') !== false, true);
$post = function (string $a, array $x = []) use ($web, $t) { $r = $web('p=market_index', $x + ['_csrf' => $t, 'action' => $a]); $p = strpos($r, '{"ok"'); return $p === false ? ['raw' => mb_substr($r, 0, 200)] : json_decode(substr($r, $p), true); };
$ws = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch(); $GLOBALS['__ws_override'] = $ws; $cfg = function () use ($db, $wid): array { $s = $db->prepare('SELECT value FROM settings WHERE name = ?'); $s->execute(['mm_' . $wid]); return mm_shape(json_decode((string)$s->fetchColumn(), true) ?: []); };
$put = function (array $x) use ($wid) { setting_json_edit('mm_' . $wid, function (array $v) use ($x) { return $x + $v; }); };
$sent = []; $box = function ($a, $s, $h) use (&$sent) { $sent[] = [$a, $s, $h]; };
$is('off by default', [mm_cfg()['on'], strpos($h, 'id="mx-mail"') !== false, mm_tick(time(), $box), $sent], [false, true, '', []]);
// الموعد: الأحد 8 صباحًا بتوقيت الشركة
$tz = 'Asia/Riyadh'; $at = fn(string $x) => (new DateTime($x, new DateTimeZone($tz)))->getTimestamp(); $C = mm_shape(['on' => 1, 'emails' => ['a@test.invalid'], 'day' => 7, 'from' => $at('2026-12-23 10:00')]);
$is('not before the hour', mm_due($C, $tz, $at('2026-12-27 07:59')), false); $is('at the hour', mm_due($C, $tz, $at('2026-12-27 08:00')), true); $is('late by a day', mm_due($C, $tz, $at('2026-12-28 09:00')), true); $is('too late waits a week', mm_due($C, $tz, $at('2026-12-29 08:01')), false);
$is('not right after turning on', mm_due(['from' => $at('2026-12-27 09:00')] + $C, $tz, $at('2026-12-27 09:05')), false); $is('once a week', [mm_due(['at' => $at('2026-12-27 08:02')] + $C, $tz, $at('2026-12-27 20:00')), mm_due(['at' => $at('2026-12-27 08:02')] + $C, $tz, $at('2027-01-03 08:00'))], [false, true]); $is('off or no address', [mm_due(['on' => false] + $C, $tz, $at('2026-12-27 08:00')), mm_due(['emails' => []] + $C, $tz, $at('2026-12-27 08:00'))], [false, false]);
$is('next send', mm_next(['at' => $at('2026-12-27 08:02')] + $C, $tz, $at('2026-12-27 20:00'))->format('Y-m-d H:i'), '2027-01-03 08:00');
// الحفظ من الصفحة
$is('no address refused', $post('mail', ['on' => '1', 'rev' => 0])['ok'] ?? null, false); $is('bad address refused', [$post('mail', ['on' => '1', 'rev' => 0, 'emails' => "a@test.invalid\nxx"])['ok'] ?? null, $cfg()['rev']], [false, 0]);
$r = $post('mail', ['on' => '1', 'rev' => 0, 'emails' => "A@test.invalid, b@test.invalid\na@test.invalid", 'day' => 1, 'co' => 'SA', 'sec' => 'nope', 'lang' => 'en']); $c = $cfg(); $is('saved', [$r['ok'] ?? $r, $c['on'], $c['emails'], $c['day'], $c['co'], $c['sec'], $c['lang'], $c['from'] > time() - 60], [true, true, ['a@test.invalid', 'b@test.invalid'], 1, 'SA', '', 'en', true]);
$is('an old page cannot overwrite', [$post('mail', ['rev' => 0, 'emails' => ''])['ok'] ?? null, $cfg()['on']], [false, true]);
$is('array values are safe', isset($post('mail', ['rev' => ['x'], 'emails' => ['y'], 'on' => '1'])['ok']), true);
// الإرسال
$ins = $db->prepare("INSERT INTO tenders (src, ext_id, ref, name, agency, activity, type, country, deadline, first_seen, last_seen) VALUES ('etimad', ?, ?, ?, 'جهة', 'x', 'عامة', 'SA', DATE_ADD(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), NOW())"); foreach ([1, 2, 3] as $i) { $e = 993000000 + getmypid() * 10 + $i; $ins->execute([$e, $e, 'منافسة <b>' . $i]); }
save_setting('tenders_pulled_at', gmdate('Y-m-d H:i:s')); mi_rows(true); $now = time(); $day = (int)(new DateTime('now', new DateTimeZone(rp_tz($wid))))->modify('-9 hours')->format('N'); $arm = function (array $x = []) use ($put, $now, $day) { $put($x + ['on' => true, 'emails' => ['a@test.invalid', 'b@test.invalid'], 'day' => $day, 'from' => $now - 9 * 86400, 'at' => 0]); };
tnd_cfg_edit(function (array $c) { $c['add'][] = 'منافسة'; return $c; }); $arm(['lang' => 'en']); save_setting('tenders_pulled_at', gmdate('Y-m-d H:i:s', $now - 9 * 86400)); $is('old figures are not sent', [mm_tick($now, $box), count($sent), $cfg()['at']], ['stale', 0, 0]); save_setting('tenders_pulled_at', gmdate('Y-m-d H:i:s'));
$is('sent', [mm_tick($now, $box), array_column($sent, 0)], ['ok=2 fail=0', ['a@test.invalid', 'b@test.invalid']]); [, $s, $m] = $sent[0] ?? ['', '', '']; $is('in the chosen language', [strpos($s, 'Weekly market report') === 0, strpos($m, 'dir="ltr"') !== false, strpos($m, 'Tenders open now') !== false, strpos($m, '<b>1') !== false, strpos($m, '&lt;b&gt;1') !== false], [true, true, true, false, true]);
$is('not twice', [mm_tick($now + 60, $box), count($sent), $cfg()['res']['ok']], ['', 2, 2]);
$sent = []; $arm(['lang' => 'ar']); mm_tick($now, $box); $m = $sent[0][2] ?? ''; $is('Arabic', [strpos($m, 'dir="rtl"') !== false, strpos($m, 'منافسات مفتوحة الآن') !== false], [true, true]);
$arm(); $is('a failure is counted and not retried', [mm_tick($now, function ($a) { if ($a[0] === 'a') throw new MailException('no'); }), mm_tick($now + 3600, $box), $cfg()['res']['fail']], ['ok=1 fail=1', '', 1]);
$arm(); $two = 0; mm_tick($now, function () use (&$two, $now) { $two++; mm_tick($now, function () use (&$two) { $two += 100; }); }); $is('a second run during the first sends nothing', $two, 2);
$arm(); $is('saving keeps the last send', [$post('mail', ['on' => '1', 'rev' => $cfg()['rev'], 'emails' => 'a@test.invalid', 'day' => $day])['ok'] ?? null, $cfg()['from'] < $now - 86400], [true, true]);
$is('members only on save', $post('mail', ['on' => '1', 'rev' => $cfg()['rev'], 'emails' => "a@test.invalid\nout@test.invalid", 'day' => $day])['ok'] ?? null, false);
$db->prepare("DELETE m FROM workspace_users m JOIN users u ON u.id = m.user_id WHERE m.workspace_id = ? AND u.email = 'b@test.invalid'")->execute([$wid]); $sent = []; $arm(); mm_tick($now, $box); $is('who left gets nothing', array_column($sent, 0), ['a@test.invalid']);
$put(['on' => false]); $is('cron skips the rest', strpos(mm_tick_all(), (string)$wid), false);
// من لا يملك الصلاحية
$db->prepare("UPDATE workspace_users SET role = 'viewer' WHERE workspace_id = ? AND user_id = ?")->execute([$wid, $uid]); $db->prepare('UPDATE workspaces SET created_by = NULL WHERE id = ?')->execute([$wid]); $r0 = $cfg()['rev']; $x = $post('mail', ['rev' => $r0, 'emails' => 'z@test.invalid']); $is('a viewer cannot change it', [!empty($x['ok']), $cfg()['rev'] === $r0, strpos($web('p=market_index'), 'id="mx-mail"')], [false, true, false]);
echo $bad ? "market mail: $bad of $n failed\n" : "market mail: $n checks OK\n"; exit($bad ? 1 : 0);
