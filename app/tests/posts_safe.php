<?php
// لا نشر مكرر ولا فقد بيانات حين تنشئ الخدمة المنشور ثم لا يصل ردها. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require $f;
$base = getenv('TEST_BASE2'); $mock = getenv('ZERNIO_BASE'); $bad = 0; $n = 0; $jar = tempnam(sys_get_temp_dir(), 'jar');
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$ctl = function (array $a = []) use ($mock) { $c = curl_init($mock . '/ctl'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($a ?: new stdClass())]); return json_decode((string)curl_exec($c), true); };
$web = function (string $q, ?array $post = null, bool $follow = true) use ($base, $jar) {
    $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 40];
    if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)];
    curl_setopt_array($c, $o); return html_entity_decode((string)curl_exec($c), ENT_QUOTES);
};
$csrf = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$db = db(); $mail = 'safe' . getmypid() . '@test.invalid';
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Safe', ?, ?, 'user')")->execute([$mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Safe', ?, 'approved', 'active', NOW())")->execute([$uid]); $wid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $uid]);
save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']);
$w = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch(); $GLOBALS['__ws_override'] = $w;
$web('p=pref&lang=ar'); // النصوص المفحوصة بالعربية
$web('p=login', ['_csrf' => $csrf($web('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']);
$form = function (string $q = 'p=compose') use ($web) { $h = $web($q); return [preg_match('/name="_csrf" value="([^"]+)"/', $h, $a) ? $a[1] : '', preg_match('/name="_pn" value="([^"]+)"/', $h, $b) ? $b[1] : '', $h]; };
$send = function (array $a) use ($form, $web) { [$t, $pn] = $form(); return $web('p=compose', $a + ['_csrf' => $t, '_pn' => $pn, 'accounts' => ['acc_fb1'], 'mode' => 'now']); };
$count = function (string $text) use ($ctl) { return count(array_filter($ctl()['posts'], function ($p) use ($text) { return $p['content'] === $text; })); };
$tz = new DateTimeZone(site_timezone()); $day = function (int $d, string $f = 'Y-m-d\TH:i') use ($tz) { return (new DateTime("+$d days", $tz))->setTime(10, 0)->format($f); };
$is('logged in', $form()[0] !== '', true);
// compose-01: أُنشئ المنشور ولم يصل الرد
$ctl(['fail' => ['504'], 'hide' => 3]); $h = $send(['content' => 'one']); $is('unsure is said', strpos($h, 'لم يصل رد مؤكد') !== false, true); $ctl(['hide' => 0]);
$h = $send(['content' => 'one']); $is('second press, one post', $count('one'), 1); $is('second press says so', strpos($h, 'فلم نكرره') !== false, true);
$ctl(['fail' => ['504'], 'hide' => 0]); $send(['content' => 'one b']); $is('found at once', $count('one b'), 1);
$ctl(['fail' => ['none504']]); $send(['content' => 'one c']); $is('nothing was made', $count('one c'), 0); $send(['content' => 'one c']); $is('retry makes it', $count('one c'), 1);
$ctl(['fail' => ['422']]); $send(['content' => 'one d']); $send(['content' => 'one d']); $is('refused then sent', $count('one d'), 1);
// compose-02: حفظ التعديل بلا تغيير يبقي ما لا يعرضه النموذج
$psd = ['firstComment' => 'c1', 'collaborators' => ['a'], 'userTags' => [['username' => 'u', 'x' => 0.5]], 'callToAction' => ['type' => 'BOOK']];
$ctl(['posts' => $ctl()['posts'] + ['postedit1' => ['_id' => 'postedit1', '_key' => 'k1', 'profileId' => 'prof1', 'createdAt' => gmdate('c'), 'content' => 'edit me', 'status' => 'scheduled', 'scheduledFor' => gmdate('Y-m-d\TH:i:s.000\Z', time() + 864000), 'platforms' => [['platform' => 'facebook', 'accountId' => 'acc_fb1', 'platformSpecificData' => $psd]]]]]);
[$t, $pn] = $form('p=compose&edit=postedit1'); $e = ['_csrf' => $t, '_pn' => $pn, 'edit_id' => 'postedit1', 'content' => 'edit me', 'accounts' => ['acc_fb1'], 'mode' => 'schedule', 'when' => $day(10)];
$web('p=compose', $e + ['opt' => ['acc_fb1' => ['first_comment' => 'c1']]]); $got = $ctl()['posts']['postedit1']['platforms'][0]['platformSpecificData'] ?? []; ksort($got); ksort($psd); $is('edit keeps settings', $got, $psd);
[$t, $pn] = $form('p=compose&edit=postedit1'); $web('p=compose', ['_csrf' => $t, '_pn' => $pn] + $e + ['opt' => ['acc_fb1' => ['first_comment' => '']]]); $got = $ctl()['posts']['postedit1']['platforms'][0]['platformSpecificData'] ?? []; $is('emptied field is removed', [isset($got['firstComment']), $got['collaborators'] ?? null], [false, ['a']]);
// compose-04: الموعد الإضافي والنسخة (ب)
$ctl(['fail' => ['', '504'], 'hide' => 9]); $h = $send(['content' => 'four', 'mode' => 'schedule', 'when' => $day(3), 'extra_when' => [$day(4)]]); $is('extra date is unsure, not refused', strpos($h, 'لم نتأكد من إنشائه') !== false, true); $ctl(['hide' => 0]);
$ctl(['fail' => ['', '504'], 'hide' => 9]); $h = $send(['content' => 'four b', 'mode' => 'schedule', 'when' => $day(3), 'ab_text' => 'four bb', 'ab_gap' => 24]); $is('B is unsure, not refused', [strpos($h, 'لم نتأكد من إنشاء النسخة (ب)') !== false, strpos($h, 'لم تُنشأ النسخة') !== false], [true, false]); $ctl(['hide' => 0]);
// compose-11: خصوصية تيك توك
$tt = function (string $p) use ($send) { return $send(['content' => 'tt' . $p, 'accounts' => ['acc_tt1'], 'keep_media' => [json_encode(['type' => 'video', 'url' => 'https://media.example.com/v.mp4'])], 'opt' => ['acc_tt1' => ['consent' => 1, 'privacy' => $p]]]); };
$h = $tt(''); $is('no privacy, not posted', [$count('tt'), strpos($h, 'اختر من يشاهد المنشور على تيك توك') !== false], [0, true]); $tt('EVERYONE'); $is('unknown privacy, not posted', $count('ttEVERYONE'), 0); $tt('SELF_ONLY'); $is('chosen privacy is sent', array_values(array_filter($ctl()['posts'], function ($p) { return $p['content'] === 'ttSELF_ONLY'; }))[0]['platforms'][0]['platformSpecificData']['privacyLevel'] ?? '', 'SELF_ONLY');
// compose-12: فشل حفظ طلب الموافقة لا يترك مسودة
save_setting('post_approval_' . $wid, '1'); $db->prepare('INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, ?, ?)')->execute([$wid, 'Writer', json_encode(['posts.view', 'posts.create'])]); $db->exec("UPDATE workspace_users SET role = 'r" . (int)$db->lastInsertId() . "' WHERE workspace_id = $wid"); $db->exec('RENAME TABLE post_approvals TO post_approvals_x'); $db->exec('CREATE VIEW post_approvals AS SELECT * FROM post_approvals_x WHERE 1 = 0 WITH CHECK OPTION');
$send(['content' => 'twelve']); $is('no orphan draft', $count('twelve'), 0); $db->exec('DROP VIEW post_approvals'); $db->exec('RENAME TABLE post_approvals_x TO post_approvals');
$send(['content' => 'twelve']); $is('request saved', [(int)$db->query("SELECT COUNT(*) FROM post_approvals WHERE workspace_id = $wid")->fetchColumn(), $count('twelve')], [1, 1]);
$db->exec("UPDATE workspace_users SET role = 'owner' WHERE workspace_id = $wid"); save_setting('post_approval_' . $wid, '0');
// posts-01, 02, 04, 05: العمليات السريعة
$quick = function (array $a) use ($web, $form) { static $t = null; $t = $t ?? $form()[0]; return json_decode($web('p=posts', $a + ['_csrf' => $t, 'action' => 'quick']), true) ?: []; };
$mk = function (string $id, string $text, string $st, int $d) use ($ctl) { $ctl(['posts' => $ctl()['posts'] + [$id => ['_id' => $id, '_key' => 'k1', 'profileId' => 'prof1', 'createdAt' => gmdate('c', time() - 86400), 'content' => $text, 'status' => $st, 'scheduledFor' => gmdate('Y-m-d\TH:i:s.000\Z', time() + $d * 86400), 'platforms' => [['platform' => 'facebook', 'accountId' => 'acc_fb1']]]]]); };
$mk('postq1', 'q1', 'scheduled', 5);
foreach (['repost' => ['when' => $day(20)], 'copyshift' => ['n' => 7], 'dup' => []] as $op => $x) { $c0 = $count('q1'); $a = $quick($x + ['op' => $op, 'ids' => ['postq1']]); $b = $quick($x + ['op' => $op, 'ids' => ['postq1']]); $is("$op twice", [$count('q1') - $c0, $a['ok'] ?? null, $b['ok'] ?? null, strpos((string)($b['failed']['postq1'] ?? ''), 'فلم نكررها') !== false], [1, ['postq1'], [], true]); }
$was = $ctl()['posts']['postq1']['scheduledFor']; $sh = ['op' => 'shift', 'ids' => ['postq1'], 'n' => 1, 'unit' => 'd', 'was' => ['postq1' => $was]]; $a = $quick($sh); $b = $quick($sh); $is('shift twice moves one day', [(strtotime($ctl()['posts']['postq1']['scheduledFor']) - strtotime($was)) / 86400, $a['ok'], $b['ok']], [1, ['postq1'], []]);
$ctl(['fail' => ['empty']]); $r = $quick(['op' => 'repost', 'ids' => ['postq1'], 'when' => $day(25)]); $is('no id is not success', $r['ok'] ?? null, []);
$mk('postq2', 'q2', 'draft', 5); $ctl(['fail' => ['504'], 'hide' => 9]); $f = ['op' => 'from_draft', 'ids' => ['postq2'], 'when' => $day(6)]; $a = $quick($f); $ctl(['hide' => 0]); $b = $quick($f); $is('draft scheduled once', [$a['ok'], $b['ok'], $count('q2'), isset($ctl()['posts']['postq2'])], [[], ['postq2'], 1, false]);
// posts-12: رفض مؤكد = طلب واحد، و400 يجرّب الموعد وحده مرة
foreach (['422' => 1, '403' => 1, '400' => 2] as $code => $want) { $ctl(['put' => (string)$code, 'log' => []]); $quick(['op' => 'resched', 'ids' => ['postq1'], 'when' => $day(30)]); $is("$code updates", count(array_filter($ctl()['log'], function ($x) { return strpos($x, 'PUT') === 0; })), $want); } $ctl(['put' => '']);
// posts-03: إعادة النشر التلقائي
$mk('postev', 'ever', 'published', -5); $db->prepare('INSERT INTO post_evergreen (workspace_id, post_id, every_days, next_at) VALUES (?, ?, 7, ?)')->execute([$wid, 'postev', date('Y-m-d H:i:s', time() - 60)]); $c0 = count($ctl()['posts']);
$ctl(['fail' => ['504', '504'], 'hide' => 9]); $z = new Zernio('k1'); ps_evergreen_tick($z); $db->exec("UPDATE post_evergreen SET next_at = next_at - INTERVAL 1 DAY WHERE workspace_id = $wid"); ps_evergreen_tick($z); $ctl(['hide' => 0, 'fail' => []]); $is('evergreen posts once', count($ctl()['posts']) - $c0, 1);
// queue-01: تعديل زميل
$S = function (int $d, string $t) { return ['dayOfWeek' => $d, 'time' => $t]; }; $ctl(['queues' => ['queue1' => ['_id' => 'queue1', 'name' => 'Q', 'slots' => [$S(1, '10:00')], 'active' => true, 'timezone' => 'UTC', 'isDefault' => true]]]);
$ver = function (string $h) { return preg_match('/name="ver" value="([^"]+)"/', $h, $m) ? $m[1] : ''; }; $h = $web('p=queue&edit=queue1'); $mine = ['_csrf' => $csrf($h), 'action' => 'save', 'queueId' => 'queue1', 'name' => 'Q', 'active' => 1, 'slot_day' => [2], 'slot_time' => ['12:00'], 'day' => [2], 'time' => ['12:00']]; $v1 = $ver($h);
$ctl(['queues' => ['queue1' => ['slots' => [$S(3, '15:00')]] + $ctl()['queues']['queue1']]]); $h = $web('p=queue', $mine + ['ver' => $v1]); $is('clash is shown', strpos($h, 'id="q-clash"') !== false && strpos($h, '3:00') !== false, true); $web('p=queue', $mine + ['ver' => $ver($h)]); $is('second save keeps the other edit', $ctl()['queues']['queue1']['slots'], [$S(3, '15:00')]);
$g = $web('p=queue', $mine + ['ver' => $v1, 'reshuffle' => 1]); $is('choices survive an error', [(bool)preg_match('/name="reshuffle"[^>]*checked/', $g), (bool)preg_match('/name="usetz"[^>]*checked/', $g)], [true, false]);
preg_match("/elements\.force\.value='([a-f0-9]{16})'/", $h, $q); $web('p=queue', $mine + ['ver' => $v1, 'force' => $q[1] ?? '']); $is('chosen on purpose', $ctl()['queues']['queue1']['slots'][0]['time'] ?? '', '12:00');
// queue-04: الحذف من نافذة قديمة يُرفض، و06 و07: عدد المنتظر
$ctl(['queues' => ['queue1' => ['isDefault' => true] + $ctl()['queues']['queue1'], 'queue2' => ['_id' => 'queue2', 'name' => 'Q2', 'slots' => [$S(1, '09:00')], 'active' => true, 'timezone' => 'UTC']]]);
foreach (['postw1' => ['queuedFromProfile' => 'prof1', 'queueId' => 'queue2'], 'postw2' => ['queuedFromProfile' => 'prof1'], 'postw3' => []] as $k => $x) { $mk($k, $k, 'scheduled', 5); if ($x) $ctl(['posts' => [$k => $x + $ctl()['posts'][$k]] + $ctl()['posts']]); }
$r = $web('p=queue&ajax=wait'); $j = json_decode(substr($r, (int)strpos($r, '{')), true) ?: []; $is('waiting per queue', [$j['q']['queue1']['n'] ?? null, $j['q']['queue2']['n'] ?? null], [1, 1]);
$h = $web('p=queue'); preg_match('/name="ver" value="([a-f0-9]{16})"><input type="hidden" name="queueId" value="queue2"/', $h, $q); $del = ['_csrf' => $csrf($h), 'action' => 'delete', 'queueId' => 'queue2', 'ver' => $q[1] ?? ''];
$ctl(['queues' => ['queue2' => ['slots' => [$S(4, '11:00')]] + $ctl()['queues']['queue2']] + $ctl()['queues']]); $web('p=queue', $del); $is('old window cannot delete', isset($ctl()['queues']['queue2']), true);
$h = $web('p=queue'); preg_match('/name="ver" value="([a-f0-9]{16})"><input type="hidden" name="queueId" value="queue2"/', $h, $q); $web('p=queue', ['ver' => $q[1] ?? ''] + $del); $is('fresh window deletes', isset($ctl()['queues']['queue2']), false);
foreach (['postw1', 'postw2', 'postw3'] as $k) { $ps = $ctl()['posts']; unset($ps[$k]); $ctl(['posts' => $ps]); }
// compose-03: اتصالان، يصل إلى أحدهما فقط
save_connector($db, $wid, 'zernio', ['api_key' => 'k2'], ['profile_id' => 'prof2']); $ctl(['fail' => ['', '422']]); $h = $send(['content' => 'three', 'accounts' => ['acc_fb1', 'acc_x2']]);
$on = function (string $a) use ($h) { return (bool)preg_match('/name="accounts\[\]" value="' . $a . '"\s+checked/', $h); }; $is('only the failed account stays', [$on('acc_fb1'), $on('acc_x2'), $count('three')], [false, true, 1]);
// طلبان في اللحظة نفسها: من يحجز القفل أولًا وحده ينشئ
$pl = ['content' => 'same moment', 'platforms' => [['platform' => 'facebook', 'accountId' => 'acc_fb1']], 'publishNow' => true]; $c = app_config();
$o = make_pdo($c['db_host'], $c['db_name'], $c['db_user'], $c['db_pass'], (int)($c['db_port'] ?? 3306)); $lk = 'ps_' . substr(sha1($wid . ':new:' . ps_sig($pl)), 0, 40); $is('lock taken', (int)$o->query('SELECT GET_LOCK(' . $o->quote($lk) . ', 0)')->fetchColumn(), 1);
$code = 0; try { ps_create(new Zernio('k1'), $pl); } catch (ZernioException $e) { $code = (int)$e->status; } $is('second request waits', [$code, $count('same moment')], [409, 0]);
$o->query('SELECT RELEASE_LOCK(' . $o->quote($lk) . ')'); ps_create(new Zernio('k1'), $pl); $is('then posts once', $count('same moment'), 1);
@unlink($jar); echo ($bad ? "$bad failed of $n\n" : "OK posts: $n checks\n"); exit($bad ? 1 : 0);
