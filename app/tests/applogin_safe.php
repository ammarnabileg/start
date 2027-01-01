<?php
// الدخول برمز تطبيق المصادقة عند نسيان كلمة المرور. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
require_once __DIR__ . '/ed_role.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $db = db(); $_COOKIE['lang'] = 'ar'; $db->exec("DELETE FROM login_attempts");
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$new = function () use ($base): callable { $j = tempnam(sys_get_temp_dir(), 'jar'); return function (string $q, ?array $post = null) use ($base, $j): string { $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $j, CURLOPT_COOKIEJAR => $j, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40]; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]; curl_setopt_array($c, $o); return (string)curl_exec($c); }; };
$tok = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$go = function (callable $w, string $q, array $p) use ($tok): string { return $w($q, $p + ['_csrf' => $tok($w($q))]); };
$pw = 'Safe-pass-1'; $user = function (string $k) use ($db, $pw): array { $m = $k . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute([$k, $m, password_hash($pw, PASSWORD_DEFAULT)]); $u = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES (?, ?, 'approved', 'active', NOW())")->execute([$k, $u]); $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, ?, 'active')")->execute([$nw = (int)$db->lastInsertId(), $u, ed_role($nw)]); return [$u, $m]; };
$sec = b32_enc(str_repeat('k', 20)); $code = function (int $d = 0) use ($sec) { return totp_at(b32_dec($sec), intdiv(time(), 30) + $d); }; $in = function (string $h) { return strpos($h, 'p=logout') !== false || strpos($h, '/logout') !== false; };
$rst = function (int $u) use ($db) { $db->prepare('UPDATE user_2fa SET last_step = 0 WHERE user_id = ?')->execute([$u]); $db->exec('DELETE FROM login_attempts'); };
$msg = function (string $h) { return strpos($h, 'تعذّر الدخول. تأكد من البريد') !== false; }; $page = 'p=login&via=app';
// جدول قديم بلا العمود: من فعّل التحقق قبل هذه الميزة لا يدخل بالرمز وحده
$db->exec('DROP TABLE IF EXISTS user_2fa'); $db->exec('CREATE TABLE user_2fa (user_id INT UNSIGNED PRIMARY KEY, secret TEXT NOT NULL, last_step BIGINT NOT NULL DEFAULT 0, codes TEXT NOT NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
[$u0, $m0] = $user('old'); $db->prepare('INSERT INTO user_2fa VALUES (?, ?, 0, ?, NOW())')->execute([$u0, encrypt_secret($sec), '[]']);
$w = $new(); $w('p=pref&lang=ar'); $is('login page offers it', strpos($w('p=login'), 'via=app') !== false, true);
$h = $go($w, $page, ['email' => $m0, 'code' => $code()]); $is('two-step from before the feature: refused', [$msg($h), $in($h)], [true, false]);
// تفعيل من الواجهة لعضو عادي
$rst($u0); [$u1, $m1] = $user('mem'); $a = $new(); $a('p=pref&lang=ar'); $is('member signs in', $in($go($a, 'p=login', ['email' => $m1, 'password' => $pw])), true);
$h = $go($a, 'p=account', ['action' => 'tfa_start', 'current' => $pw]); preg_match('/tfa-key">([^<]+)</', $h, $k); $k = b32_dec(str_replace(' ', '', $k[1] ?? '')); $is('an ordinary member can set it up', [strlen($k), strpos($h, 'name="both" value="1"') !== false], [20, true]);
$DBG = $go($a, 'p=account', ['action' => 'tfa_enable', 'code' => totp_at($k, intdiv(time(), 30))]); $r = tfa_row($u1); if (!$r) { preg_match_all('/(?:data-flash|role="(?:alert|status)")[^>]*>.{0,300}/s', $DBG, $dm); echo 'FAIL dbg ', mb_substr(strip_tags(implode(' | ', $dm[0])), 0, 400), strlen($DBG), "\n"; } $is('turned on with the choice', (int)($r['app_login'] ?? -1), 1); $is('the older row stays off', (int)tfa_row($u0)['app_login'], 0);
$db->prepare('UPDATE user_2fa SET secret = ? WHERE user_id = ?')->execute([encrypt_secret($sec), $u1]);
// الدخول بالرمز
$rst($u1); $b = $new(); $b('p=pref&lang=ar'); $c = $code(); $h = $go($b, $page, ['email' => strtoupper($m1), 'code' => substr($c, 0, 3) . ' ' . substr($c, 3)]); $is('signs in with the code alone', [$in($h), strpos($h, 'دخلت برمز التطبيق') !== false], [true, true]);
$b2 = $new(); $b2('p=pref&lang=ar'); $is('the same code does not work twice', $msg($go($b2, $page, ['email' => $m1, 'code' => $c])), true);
$q = $db->prepare("SELECT COUNT(*) FROM activity_log WHERE user_id = ? AND action = 'security.app_login'"); $q->execute([$u1]); $is('logged once', (int)$q->fetchColumn(), 1);
// رسالة واحدة لكل رفض
$rst($u1); $x = $new(); $x('p=pref&lang=ar'); $e = []; foreach ([['nobody@test.invalid', $code()], [$m1, '000000'], [$m0, $code()], [$m1, 'ABCD-EFGH-JKLM']] as [$em, $cd]) { $h = $go($x, $page, ['email' => $em, 'code' => $cd]); preg_match('/auth-alert--error.*?<\/div>/s', $h, $mm); $e[] = md5($mm[0] ?? 'none' . $em); $db->exec('DELETE FROM login_attempts'); } $is('one message for every refusal', count(array_unique($e)), 1);
$db->prepare("UPDATE users SET status = 'suspended' WHERE id = ?")->execute([$u1]); $rst($u1); $is('a suspended account is refused', $msg($go($x, $page, ['email' => $m1, 'code' => $code()])), true); $db->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$u1]);
// الحد: للبريد المسجّل وغيره سواء، ولا يمس الدخول بكلمة المرور والرمز
foreach ([$m1, 'ghost@test.invalid'] as $em) { $rst($u1); $l = false; for ($i = 0; $i < 5; $i++) { $er = null; tfa_direct($em, '000000', false, $er); $db->exec("DELETE FROM login_attempts WHERE ip NOT LIKE 'apl:%'"); } $er = null; $is('limit ' . ($em === $m1 ? 'known' : 'unknown'), [tfa_direct($em, $code(), false, $er), strpos((string)$er, 'محاولات كثيرة') === 0], [null, true]); }
for ($i = 0; $i < 5; $i++) { $er = null; tfa_direct($m1, '000000', false, $er); } $db->exec("DELETE FROM login_attempts WHERE ip NOT LIKE 'apl:%'"); $y = $new(); $y('p=pref&lang=ar'); $is('password alone is enough, even while the code is limited', $in($go($y, 'p=login', ['email' => $m1, 'password' => $pw])), true);
$rst($u1); $er = null; $is('maintenance keeps members out', tfa_direct($m1, $code(), true, $er), null);
// كلمة مرور جديدة دون القديمة، لهذه الجلسة وحدها ولربع ساعة
$h = $b('p=account'); $f = substr($h, (int)strpos($h, 'id="ac-pw"'), 2500); $is('no old password asked', strpos($f, 'name="current"'), false); $h = $y('p=account'); $f = substr($h, (int)strpos($h, 'id="ac-pw"'), 2500); $is('a normal session is still asked', strpos($f, 'name="current"') !== false, true);
$go($y, 'p=account', ['action' => 'password', 'new' => 'Hijack-pass-77', 'new2' => 'Hijack-pass-77']); $hh = function () use ($db, $u1) { $q = $db->prepare('SELECT password_hash FROM users WHERE id = ?'); $q->execute([$u1]); return (string)$q->fetchColumn(); }; $is('and refused without it', password_verify($pw, $hh()), true); $db->exec('DELETE FROM login_attempts');
$go($b, 'p=account', ['action' => 'password', 'new' => 'Zq-new-pass-9184', 'new2' => 'Zq-new-pass-9184']); $is('new password set after a code sign-in', password_verify('Zq-new-pass-9184', $hh()), true);
$go($b, 'p=account', ['action' => 'password', 'new' => 'Zq-other-pass-55', 'new2' => 'Zq-other-pass-55']); $is('only once', password_verify('Zq-new-pass-9184', $hh()), true); $db->exec('DELETE FROM login_attempts');
$rst($u1); $go($b, 'p=account', ['action' => 'tfa_app', 'to' => '0', 'current' => 'Zq-new-pass-9184', 'code' => $code()]); $is('both can be required', (int)tfa_row($u1)['app_login'], 0);
$rst($u1); $z = $new(); $z('p=pref&lang=ar'); $h = $go($z, 'p=login', ['email' => $m1, 'password' => 'Zq-new-pass-9184']); $is('then the password alone is not enough', [$in($h), strpos($h, 'name="step" value="code"') !== false], [false, true]);
$z2 = $new(); $z2('p=pref&lang=ar'); $is('nor the code alone', $msg($go($z2, $page, ['email' => $m1, 'code' => $code()])), true); $rst($u1); $is('password then code signs in', $in($go($z, 'p=login', ['step' => 'code', 'code' => $code()])), true);
$rst($u1); $go($z, 'p=account', ['action' => 'tfa_app', 'to' => '1', 'current' => 'Zq-new-pass-9184', 'code' => $code()]); $v = $new(); $v('p=pref&lang=ar'); $is('turned off again: either one', [(int)tfa_row($u1)['app_login'], $in($go($v, 'p=login', ['email' => $m1, 'password' => 'Zq-new-pass-9184']))], [1, true]);
$is('english', strpos((function () use ($new, $page) { $w = $new(); $w('p=pref&lang=en'); return $w($page); })(), 'Sign in with an app code') !== false, true);
echo $bad ? "$bad failed of $n\n" : "OK app sign-in: $n checks\n"; exit($bad ? 1 : 0);
