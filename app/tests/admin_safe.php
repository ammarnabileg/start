<?php
// إدارة المنصة: المستخدمون والشركات، بمدير وبمدير ثانٍ وبعضو عادي. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $db = db(); $k = getmypid();
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$tok = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$as = function (string $mail) use ($base, $tok): callable { $j = tempnam(sys_get_temp_dir(), 'jar');
    $w = function (string $q, ?array $post = null) use ($base, $j): string { $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $j, CURLOPT_COOKIEJAR => $j, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40]; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]; curl_setopt_array($c, $o); return (string)curl_exec($c); };
    $w('p=pref&lang=ar'); $w('p=login', ['_csrf' => $tok($w('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']); return $w; };
$user = function (string $n, string $role = 'user') use ($db, $k): array { $m = "$n$k@test.invalid"; $db->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)')->execute([$n, $m, password_hash('Safe-pass-1', PASSWORD_DEFAULT), $role]); return [(int)$db->lastInsertId(), $m]; };
$co = function (string $n, int $owner, array $x = []) use ($db): int { $x += ['approval_status' => 'approved', 'sub_status' => 'active', 'sub_end' => null]; $db->prepare('INSERT INTO workspaces (name, created_by, approval_status, sub_status, sub_end) VALUES (?, ?, ?, ?, ?)')->execute([$n, $owner, $x['approval_status'], $x['sub_status'], $x['sub_end']]); $i = (int)$db->lastInsertId(); $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$i, $owner]); return $i; };
$one = function (string $s, array $a = []) use ($db) { $q = $db->prepare($s); $q->execute($a); return $q->fetchColumn(); };
[$a1, $m1] = $user('boss', 'admin'); [$a2, $m2] = $user('second', 'admin'); [$u, $mu] = $user('member'); $w1 = $co("شركة نور $k", $u); $w = $as($m1);
$up = function (array $p) use ($w, $tok): string { return $w('p=admin_users', $p + ['_csrf' => $tok($w('p=admin_users')), 'admin_password' => 'Safe-pass-1']); };
$logs = function (string $a) use ($one, $a1): int { return (int)$one('SELECT COUNT(*) FROM activity_log WHERE user_id = ? AND action = ?', [$a1, $a]); }; $hash = function (int $i) use ($one) { return $one('SELECT password_hash FROM users WHERE id = ?', [$i]); };
// صلاحيات: عضو عادي لا يصل، ومدير لا يغيّر كلمة مرور مدير آخر
$wm = $as($mu); $h = $wm('p=admin_users&ws_find=' . $k); $is('a member cannot search companies', strpos($h, '"l"') === false && strpos($h, 'REQ-') === false, true);
$o = $hash($a2); $up(['action' => 'password', 'id' => $a2, 'password' => 'New-pass-77']); $h = $up(['action' => 'pass_link', 'id' => $a2]); $is('users-02 another admin is protected', [$hash($a2) === $o, strpos($h, '"link"') !== false, (int)$one('SELECT COUNT(*) FROM password_resets WHERE user_id = ?', [$a2])], [true, false, 0]);
$o = $hash($u); $up(['action' => 'password', 'id' => $u, 'password' => 'New-pass-77']); $is('users-02 a member can be changed', $hash($u) !== $o, true);
$up(['action' => 'suspend', 'id' => $a2]); $is('users-07 an admin is not suspended', $one('SELECT COALESCE(status, \'active\') FROM users WHERE id = ?', [$a2]), 'active');
$up(['action' => 'suspend', 'id' => $u]); $up(['action' => 'suspend', 'id' => $u]); $is('users-08 one log for two presses', $logs('admin.user_suspend'), 1); $up(['action' => 'activate', 'id' => $u]); $up(['action' => 'activate', 'id' => $u]); $is('users-08 activate too', $logs('admin.user_activate'), 1);
// الاسم والشركة
$mk = function (string $n, array $x = []) use ($up, $k, $one): array { static $i = 0; $m = 'new' . (++$i) . "x$k@test.invalid"; $h = $up($x + ['action' => 'create', 'name' => $n, 'email' => $m, 'password' => 'Safe-pass-1']); return [(int)$one('SELECT COUNT(*) FROM users WHERE email = ?', [$m]), $h]; };
$is('users-09 invisible name', $mk("\u{200B}\u{200F}")[0], 0); $is('users-09 long name refused', $mk(str_repeat('ا', 200))[0], 0); $is('users-09 120 is fine', $mk(str_repeat('ب', 120))[0], 1);
$wp = $co("Pending $k", $u, ['approval_status' => 'pending_review']); $r = $mk('Owner', ['workspace' => $wp, 'ws_role' => 'owner']); $is('users-10 pending company is mentioned', [$r[0], strpos($r[1], 'لن يتمكن هذا الحساب') !== false], [1, true]);
$is('users-10 typed but not chosen', $mk('Typed', ['workspace_q' => 'abc', 'workspace' => 0])[0], 0);
$f = function (string $q) use ($w) { return json_decode($w('p=admin_users&ws_find=' . rawurlencode($q)), true); }; $is('users-05 finds on typing', [array_column($f("شركه نور $k")['l'], 'id'), array_column($f("REQ $w1")['l'], 'id'), $f("Pending $k")['l'][0]['w'] !== ''], [[$w1], [$w1], true]);
$is('users-05 companies are not in the page', strpos($w('p=admin_users&q=zzz'), "Pending $k"), false);
$h = $w('p=admin_users&q=' . rawurlencode("second$k")); preg_match_all('#<bdi class="text-ink-500">(\d+)</bdi></a>#', $h, $m); $is('users-12 counts follow the search', array_map('intval', $m[1]), [1, 1, 0, 1]);
// الشركات
$card = function (int $id) use ($w): array { $h = $w('p=admin_workspaces&tab=all&q=%23' . $id); $g = function (string $x) use ($h) { return preg_match('/data-v-' . $x . '="([^"]*)"/', $h, $m) ? $m[1] : null; }; return ['h' => $h, 'ver' => $g('ver')]; };
$wsp = function (int $id, array $p) use ($w, $tok, $card): string { $c = $card($id); return $w('p=admin_workspaces&tab=all&q=%23' . $id, $p + ['id' => $id, 'ver' => $c['ver'], '_csrf' => $tok($c['h'])]); };
$row = function (int $id) use ($db) { return $db->query("SELECT name, sub_status, sub_end FROM workspaces WHERE id = $id")->fetch(PDO::FETCH_NUM); };
$td = platform_today(); $past = date('Y-m-d', strtotime("$td -9 days")); $w2 = $co("Late $k", $u, ['sub_status' => 'past_due', 'sub_end' => $td]);
$h = $wsp($w2, ['action' => 'extend', 'days' => 5]); $is('ws-03 past due is said', [$row($w2)[1], $row($w2)[2], strpos($h, 'حالته ما زالت') !== false], ['past_due', date('Y-m-d', strtotime("$td +5 days")), true]);
foreach (['active', 'trialing', 'past_due'] as $s) { $x = $co("Open $s $k", $u, ['sub_status' => $s]); $wsp($x, ['action' => 'extend', 'days' => 5]); $is("ws-03 open-ended $s stays open", $row($x)[2], null); }
$h = $wsp($w2, ['action' => 'billing', 'sub_status' => 'trialing', 'sub_end' => $past]); $is('ws-04 past date on a trial', strpos($h, 'تاريخ النهاية مضى') !== false, true); $h = $wsp($w2, ['action' => 'billing', 'sub_status' => 'canceled', 'sub_end' => $past]); $is('ws-04 not for a cancelled one', strpos($h, 'تاريخ النهاية مضى'), false);
$c = $card($w1); $db->exec("UPDATE workspaces SET plan = 'moved' WHERE id = $w1"); $w('p=admin_workspaces', ['_csrf' => $tok($c['h']), 'action' => 'rename', 'id' => $w1, 'ver' => $c['ver'], 'new_name' => 'Old page']); $w('p=admin_workspaces', ['_csrf' => $tok($c['h']), 'action' => 'owner', 'id' => $w1, 'ver' => $c['ver'], 'owner' => $m2]);
$is('ws-05 an old page changes nothing', [$row($w1)[0], (int)$one('SELECT COUNT(*) FROM workspace_users WHERE workspace_id = ? AND user_id = ?', [$w1, $a2])], ["شركة نور $k", 0]);
save_setting('apify_cap_' . $w1, '70'); $cp = function (string $v, string $was) use ($wsp, $w1, $one) { $wsp($w1, ['action' => 'apify_cap', 'cap' => $v, 'was' => $was]); return $one('SELECT value FROM settings WHERE name = ?', ['apify_cap_' . $w1]); }; $is('ws-06 limit', [$cp('abc', '70'), $cp('-5', '70'), $cp('90', '10'), $cp('٩٠', '70')], ['70', '70', '70', '90']);
$wsp($w1, ['action' => 'rename', 'new_name' => "\u{200B}"]); $is('ws-07 invisible name', $row($w1)[0], "شركة نور $k"); $h = $wsp($w1, ['action' => 'rename', 'new_name' => "Late $k"]); $is('ws-07 same name is mentioned', [$row($w1)[0], strpos($h, 'الاسم نفسه مستعمل') !== false], ["Late $k", true]); $wsp($w1, ['action' => 'rename', 'new_name' => "شركة نور $k"]);
$has = function (string $q) use ($w, $w1): bool { return strpos($w('p=admin_workspaces&tab=all&q=' . rawurlencode($q)), '>' . ws_request_no($w1) . '<') !== false; }; $is('ws-09 search', array_map($has, [(string)$w1, "REQ $w1", "شركه نور $k", ws_request_no($w1), "nothing $k"]), [true, true, true, true, false]);
$wsp($w2, ['action' => 'billing', 'sub_status' => 'active', 'sub_end' => '2030-01-02', 'payment_verified' => 1]); $h = $card($w2)['h']; $is('ws-10 payment in the card and the log', [substr_count($h, 'تم التحقق من الدفع') >= 3, strpos($h, '+ paid')], [true, false]);
$nm = function () { return substr_count((string)@file_get_contents((string)getenv('MOCK_SMTP')), 'Subject:'); }; $is('ws-12 owner mail is off by default', substr_count($card($w2)['h'], 'name="tell" value="1" checked'), 0);
// بلا نشاط: النتيجة نفسها مع القراءة الأسرع
$wi = $co("Idle $k", $u); $db->exec("UPDATE workspaces SET created_at = NOW() - INTERVAL 60 DAY WHERE id IN ($wi, $w1)"); $ins = $db->prepare('INSERT INTO activity_log (user_id, workspace_id, action, created_at) VALUES (?, ?, ?, NOW() - INTERVAL ? DAY)');
foreach ([[$u, $wi, 'login', 30], [$u, $wi, 'login', 20], [$u, $wi, 'admin.ws_enter', 1], [$a1, $wi, 'login', 1], [$u, $w1, 'login', 3]] as $r) $ins->execute($r);
$idle = $db->query('SELECT id FROM workspaces w WHERE id IN (' . "$wi, $w1) AND " . po_idle_where())->fetchAll(PDO::FETCH_COLUMN); $is('ws-08 idle', [array_map('intval', $idle), (int)$db->query('SELECT TIMESTAMPDIFF(DAY, ' . po_last_sql() . ", NOW()) FROM workspaces w WHERE id = $wi")->fetchColumn()], [[$wi], 20]);
echo $bad ? "admin_safe: $bad of $n failed\n" : "OK: admin_safe $n checks\n"; exit($bad ? 1 : 0);
