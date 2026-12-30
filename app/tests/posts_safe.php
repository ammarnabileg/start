<?php
// لا نشر مكرر ولا فقد بيانات حين تنشئ الخدمة المنشور ثم لا يصل ردها. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
require_once __DIR__ . '/ed_role.php';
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
// posts-09 و10 و11: ساعات مختلفة، وحد X، والنص الخاص بكل حساب
$db->exec("DELETE FROM post_evergreen WHERE workspace_id = $wid"); $db->exec("DELETE FROM settings WHERE name = 'ps_ever_slot_$wid'"); $long = str_repeat('كلمة ', 54) . 'نهاية'; $tw = [['platform' => 'twitter', 'accountId' => 'acc_x9']];
save_setting('ps_blackout_' . $wid, json_encode([['days' => range(0, 6), 'from' => '11:00', 'to' => '12:00']]));
foreach (['posteva' => ['content' => 'eva'], 'postevb' => ['content' => $long, 'platforms' => $tw], 'postevc' => ['content' => 'evc', 'platforms' => [['platform' => 'facebook', 'accountId' => 'acc_fb1', 'customContent' => 'own words']]]] as $id => $x) { $mk($id, $x['content'], 'published', -5); $ctl(['posts' => [$id => $x + $ctl()['posts'][$id]] + $ctl()['posts']]); $db->prepare('INSERT INTO post_evergreen (workspace_id, post_id, every_days, next_at) VALUES (?, ?, 7, ?)')->execute([$wid, $id, date('Y-m-d H:i:s', time() - 60)]); }
$old = $ctl()['posts']; ps_evergreen_tick(new Zernio('k1')); $new = array_values(array_diff_key($ctl()['posts'], $old)); $hrs = array_map(function ($p) use ($tz) { return (new DateTime($p['scheduledFor']))->setTimezone($tz)->format('H:i'); }, $new); sort($hrs); $is('three different hours outside the blocked one', $hrs, ['09:00', '10:00', '12:00']);
$txt = array_column($new, 'content'); $lx = array_values(array_filter($txt, function ($t) { return strpos($t, 'كلمة') !== false; })); $is('fits X and no added call to action', [count($lx), cpl_x_len($lx[0] ?? '') <= 280, count(preg_grep('/قدّم|شارك|راسلنا|Apply|Share/u', $txt))], [1, true, 0]);
$cu = array_values(array_filter(array_map(function ($p) { return $p['platforms'][0]['customContent'] ?? ''; }, $new)));
$is('own text is kept', [count($cu), strpos($cu[0] ?? '', 'own words') !== false], [1, true]); $db->exec("DELETE FROM post_evergreen WHERE workspace_id = $wid");
// posts-07 و08: قواعد الأوقات الممنوعة وتنبيه الخادم
$rule = function (array $r) use ($quick, $web, &$tok, $form) { [$t] = $form('p=compose&r=' . mt_rand()); return json_decode($web('p=posts', ['_csrf' => $t, 'action' => 'blackout', 'rules' => json_encode($r)]), true) ?: []; }; $ev = range(0, 6);
$r = $rule([['days' => $ev, 'from' => '99:99', 'to' => '25:70'], ['days' => $ev, 'from' => '10:00', 'to' => '10:00'], ['days' => $ev, 'from' => '22:00', 'to' => '02:00']]); $is('only the valid rule is saved', [count($r['rules'] ?? []), ($r['note'] ?? '') !== ''], [1, true]);
$b = function (string $s) use ($tz) { return ps_blackout(new DateTime($s, $tz)); }; save_setting('ps_blackout_' . $wid, json_encode([['days' => [5], 'from' => '22:00', 'to' => '02:00']]));
$is('crosses midnight', [$b('2027-01-01 23:30'), $b('2027-01-02 01:30'), $b('2027-01-02 02:00'), $b('2027-01-01 01:30'), $b('2027-01-02 23:30')], [true, true, false, false, false]); $rule([['days' => $ev, 'from' => '22:00', 'to' => '02:00']]);
$mk('postq3', 'q3', 'scheduled', 5); $w1 = substr($day(31), 0, 10); $a = $quick(['op' => 'resched', 'ids' => ['postq3'], 'when' => $w1 . 'T23:30']); $c = $quick(['op' => 'resched', 'ids' => ['postq3'], 'when' => $w1 . 'T15:00']); $is('warned, not blocked', [$a['ok'], $a['warn'], $c['ok'], $c['warn']], [['postq3'], ['postq3'], ['postq3'], []]); $rule([]);
// posts-13: الاستبدال في التعليق الأول
$ctl(['posts' => ['postq3' => ['platforms' => [['platform' => 'facebook', 'accountId' => 'acc_fb1', 'platformSpecificData' => ['firstComment' => 'price 99 now']]]] + $ctl()['posts']['postq3']] + $ctl()['posts']]);
$a = $quick(['op' => 'replace', 'ids' => ['postq3'], 'find' => '99', 'repl' => '79']); $is('replaced in the first comment', [$a['ok'] ?: $a['failed'], $ctl()['posts']['postq3']['platforms'][0]['platformSpecificData']['firstComment'] ?? ''], [['postq3'], 'price 79 now']);
// posts-06: مسودة موعدها بعد 50 يومًا
$mk('postq4', 'far draft', 'draft', 50); $ctl(['posts' => ['postq4' => ['createdAt' => date('c', time() - 200 * 86400)] + $ctl()['posts']['postq4']] + $ctl()['posts']]);
$cal = function (int $a, int $b, string $st = '') use ($web, $day) { return array_column(json_decode($web('p=posts&ajax=cal&from=' . substr($day($a), 0, 10) . '&to=' . substr($day($b), 0, 10) . "&status=$st"), true)['items'] ?? [], 'id'); };
$is('future draft in the calendar', [in_array('postq4', $cal(45, 60), true), in_array('postq4', $cal(45, 60, 'draft'), true), in_array('postq4', $cal(45, 60, 'published'), true), array_count_values($cal(-5, 60))['postq4'] ?? 0], [true, true, false, 1]);
// posts-16 و17: أهداف الحسابات
$goal = function (array $g) use ($web, $form) { [$t] = $form('p=compose&r=' . mt_rand()); return json_decode($web('p=posts', ['_csrf' => $t, 'action' => 'goals', 'goals' => json_encode($g)]), true) ?: []; }; $saved = function () use ($db, $wid) { return json_decode((string)$db->query("SELECT value FROM settings WHERE name = 'post_goals_$wid'")->fetchColumn(), true); };
$goal(['acc_fb1' => 5, 'acc_ig1' => 3]); $r = $goal(['NOPE' => 5]); $is('unknown account is refused', [$r['ok'] ?? null, $saved()], [false, ['acc_fb1' => 5, 'acc_ig1' => 3]]);
$goal(['acc_fb1' => 7]); $is('owner can clear a goal', $saved(), ['acc_fb1' => 7]);
$rm = 'safem' . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Lim', ?, ?, 'user')")->execute([$rm, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $u2 = (int)$db->lastInsertId(); $goal(['acc_fb1' => 5, 'acc_ig1' => 3]);
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, '" . ed_role((int)$wid) . "', 'active')")->execute([$wid, $u2]); save_setting('acc_perm_' . $wid, json_encode([$u2 => ['acc_ig1']])); $jar2 = tempnam(sys_get_temp_dir(), 'jar');
$as2 = function (string $q, ?array $post = null) use ($base, $jar2) { $c = curl_init($base . '/index.php?' . $q); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar2, CURLOPT_COOKIEJAR => $jar2, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40] + ($post !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)] : [])); return html_entity_decode((string)curl_exec($c), ENT_QUOTES); };
$as2('p=login', ['_csrf' => $csrf($as2('p=login')), 'email' => $rm, 'password' => 'Safe-pass-1']); $t = $csrf($as2('p=compose')); $r = json_decode($as2('p=posts', ['_csrf' => $t, 'action' => 'goals', 'goals' => json_encode(['acc_ig1' => 9])]), true); $is('limited member keeps the others', [$r['ok'] ?? null, $saved()], [true, ['acc_ig1' => 9, 'acc_fb1' => 5]]);
$r = json_decode($as2('p=posts', ['_csrf' => $t, 'action' => 'goals', 'goals' => json_encode(['acc_tt1' => 9])]), true); $is('and cannot set an account they do not see', $r['ok'] ?? null, false); @unlink($jar2);
// compose-18: نشران متزامنان لا يمحو أحدهما سجل الآخر، و25: فيديو «انشر الآن» لا يظهر «مجدول»
save_setting('cp_recent_' . $wid, '[]'); $send(['content' => 'rec one']); $send(['content' => 'rec two']); $q = $db->prepare('SELECT value FROM settings WHERE name = ?'); $q->execute(['cp_recent_' . $wid]); $is('both kept in the recent log', count((array)json_decode((string)$q->fetchColumn(), true)), 2);
$send(['content' => 'vid now', 'keep_media' => [json_encode(['type' => 'video', 'url' => 'https://media.example.com/v2.mp4'])]]); $is('video now is shown as processing', strpos($web('p=posts&status=scheduled'), 'قيد المعالجة') !== false, true);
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
// R3-18: حذف طابور مع نقل منشوراته: لا يُحذف إلا بعد أن يفرغ
$keepQ = $ctl()['queues']; $keepP = $ctl()['posts']; $dv = function () use ($web, $csrf) { $h = $web('p=queue'); preg_match('/name="ver" value="([a-f0-9]{16})"><input type="hidden" name="queueId" value="queue2"/', $h, $q); return ['_csrf' => $csrf($h), 'action' => 'delete', 'queueId' => 'queue2', 'ver' => $q[1] ?? '']; };
$fin = function () { for ($i = 0; $i < 40 && !in_array(pub_queue_rs()['s'] ?? '', ['done', 'cut'], true); $i++) usleep(250000); return pub_queue_rs(); };
$web('p=queue', $dv() + ['posts' => 'move', 'to' => 'queue2']); $is('move needs another queue', isset($ctl()['queues']['queue2']), true);
$ctl(['qstuck' => 1]); $web('p=queue', $dv() + ['posts' => 'move', 'to' => 'queue1']); $x = $fin(); $is('unconfirmed move keeps the queue', [$x['s'] ?? '', $x['del'] ?? null, $x['bad'] ?? 0, isset($ctl()['queues']['queue2'])], ['done', false, 1, true]);
$ctl(['qstuck' => 0]); $web('p=queue', $dv() + ['posts' => 'move', 'to' => 'queue1']); $x = $fin(); $p = $ctl()['posts']; $is('posts move then the queue goes', [$x['del'] ?? null, $x['moved'] ?? 0, $p['postw1']['queueId'] ?? '', $p['postw1']['scheduledFor'] !== $keepP['postw1']['scheduledFor'], $p['postw2']['scheduledFor'] === $keepP['postw2']['scheduledFor'], isset($ctl()['queues']['queue2'])], [true, 1, 'queue1', true, true, false]);
$ctl(['queues' => $keepQ, 'posts' => $keepP]); ZernioMulti::forWorkspace($wid)->freshen(); $web('p=queue', $dv() + ['posts' => 'keep']); $is('keep leaves the times', [isset($ctl()['queues']['queue2']), $ctl()['posts']['postw1']['scheduledFor']], [false, $keepP['postw1']['scheduledFor']]); $ctl(['queues' => $keepQ, 'posts' => $keepP]); ZernioMulti::forWorkspace($wid)->freshen();
// queue-14 إيقاف من البطاقة، و10 توزيع بعد الحفظ، و09 لا معاينة قبل ظهور الصفحة، و13 ساعة الطابور
$ctl(['pvn' => 0]); $h = $web('p=queue'); $is('no preview before the page', $ctl()['pvn'] ?? 0, 0); preg_match('/name="ver" value="([a-f0-9]{16})"><input type="hidden" name="queueId" value="queue2"/', $h, $q); $tg = ['_csrf' => $csrf($h), 'action' => 'toggle', 'queueId' => 'queue2', 'ver' => $q[1] ?? ''];
$before = $ctl()['queues']['queue2']; $web('p=queue', $tg); $x = $ctl()['queues']['queue2']; $is('toggle keeps slots and zone', [$x['active'], $x['slots'], $x['timezone'], $x['name']], [false, $before['slots'], 'UTC', 'Q2']); $web('p=queue', $tg); $is('old window cannot toggle', $ctl()['queues']['queue2']['active'], false);
$h = $web('p=queue&edit=queue2'); $web('p=queue', ['_csrf' => $csrf($h), 'action' => 'save', 'queueId' => 'queue2', 'ver' => $ver($h), 'name' => 'Q2', 'active' => 1, 'reshuffle' => 1, 'slot_day' => [1], 'slot_time' => ['09:00']]); for ($i = 0; $i < 20 && (pub_queue_rs()['s'] ?? '') !== 'done'; $i++) usleep(300000); $is('redistribute finishes after the reply', [pub_queue_rs()['s'] ?? '', $ctl()['queues']['queue2']['active']], ['done', true]);
// التوزيع: الكل بترتيبه على المواعيد، والزحمة لا توقفه، والخطة المتوقفة تكمل، والموعد المحدد يبقى إن لم يختر «الكل»
$keepP = $ctl()['posts']; $keepQ = $ctl()['queues']; $rd = []; $t0 = strtotime('tomorrow 03:30 UTC'); for ($i = 0; $i < 230; $i++) $rd["rd$i"] = ['_id' => "rd$i", '_key' => 'k1', 'profileId' => 'prof1', 'status' => 'scheduled', 'content' => "rd text $i", 'scheduledFor' => gmdate('Y-m-d\TH:i:s.000\Z', $t0 + $i * 3600), 'platforms' => [['platform' => 'linkedin', 'accountId' => 'acc_fb1']]];
$rd['rdq'] = ['scheduledFor' => gmdate('Y-m-d\TH:i:s.000\Z', $t0 + 1800), 'content' => 'other queue', 'queuedFromProfile' => 'prof1', 'queueId' => 'queue2'] + $rd['rd0']; $rd['rdq']['_id'] = 'rdq'; $rd['rdc'] = ['_id' => 'rdc'] + $rd['rd5']; // نسخة من rd5 بموعده
$sl = []; for ($d = 0; $d < 7; $d++) foreach (['06:00', '10:00', '15:00', '22:00'] as $hm) $sl[] = [$d, $hm];
$ctl(['posts' => $rd, 'pg' => 1, 'busy' => 3, 'queues' => ['queue1' => ['timezone' => 'Asia/Kuwait', 'active' => true] + $keepQ['queue1'], 'queue2' => ['active' => true] + $keepQ['queue2']]]); ZernioMulti::forWorkspace($wid)->freshen();
$go = function (string $scope) use ($web, $csrf, $ver, $sl) { $h = $web('p=queue&edit=queue1'); $web('p=queue', ['_csrf' => $csrf($h), 'action' => 'save', 'queueId' => 'queue1', 'ver' => $ver($h), 'name' => 'Q', 'active' => 1, 'reshuffle' => 1, 'scope' => $scope, 'slot_day' => array_column($sl, 0), 'slot_time' => array_column($sl, 1)]); for ($i = 0; $i < 120 && (pub_queue_rs()['s'] ?? '') !== 'done'; $i++) usleep(300000); return pub_queue_rs(); };
$x = $go('queue'); $is('timed posts stay and are counted', [$x['s'], $x['rest'] ?? 0, $ctl()['posts']['rd0']['scheduledFor'] === $rd['rd0']['scheduledFor']], ['done', 231, true]);
$x = $go('all'); $p = $ctl()['posts']; $at = function (string $id) use (&$p) { return strtotime($p[$id]['scheduledFor']); }; $kt = array_map(function ($i) use ($at) { return $at("rd$i"); }, range(0, 229)); $so = $kt; sort($so);
$is('every post moved in order, one per slot', [$x['s'], $x['bad'], $kt === $so, count(array_unique($kt)), array_values(array_diff(array_unique(array_map(function ($t) { return (new DateTime("@$t"))->setTimezone(new DateTimeZone('Asia/Kuwait'))->format('H:i'); }, $kt)), array_column($sl, 1)))], ['done', 0, true, 230, []]);
$is('copy stays with its twin, other queue untouched, busy retried', [$at('rdc') === $at('rd5'), $p['rdq']['scheduledFor'] === $rd['rdq']['scheduledFor'], $ctl()['busy']], [true, true, 0]);
$at1 = time() + 9 * 86400; save_setting('q_rj_' . $wid, json_encode(['k' => 'x', 'slots' => [$S(1, '09:00')], 'tz' => 'UTC', 'n' => 2, 'i' => 0, 'todo' => [['rd0', $at1, $at('rd0')], ['rd1', $at1 + 3600, $at('rd1') + 7200]], 'st' => ['at' => time() - 90, 'n' => 'Q', 'moved' => 0, 'bad' => 0, 'why' => '']])); pub_queue_rs(['s' => 'run', 'job' => 1, 'at' => time() - 90, 'n' => 'Q']);
$web('p=ai_tick'); for ($i = 0; $i < 30 && (pub_queue_rs()['s'] ?? '') !== 'done'; $i++) usleep(300000); $o1 = $at('rd1'); $p = $ctl()['posts']; $is('a stopped plan resumes, an edited post is left', [pub_queue_rs()['s'], pub_queue_rs()['moved'] ?? 0, $at('rd0') === $at1, $at('rd1') === $o1], ['done', 1, true, true]);
$sp = prq_slots([$S(0, '02:30')], 'Europe/Berlin', 60); $is('clock change keeps one slot a week', [count($sp), count(array_unique($sp))], [60, 60]);
$ctl(['posts' => $keepP, 'queues' => $keepQ, 'pg' => 0, 'busy' => 0]); ZernioMulti::forWorkspace($wid)->freshen();
$is('zone label', [strpos(pub_tz_label('Asia/Riyadh'), 'GMT+3') !== false, strpos(pub_tz_label('Asia/Riyadh'), 'Riyadh')], [true, false]); $is('slot count words', [pub_queue_n(1), pub_queue_n(3), pub_queue_n(11)], ['موعد واحد في الأسبوع', '3 مواعيد في الأسبوع', '11 موعدًا في الأسبوع']);
$h = $web('p=queue'); preg_match('/name="ver" value="([a-f0-9]{16})"><input type="hidden" name="queueId" value="queue2"/', $h, $q); $del = ['_csrf' => $csrf($h), 'action' => 'delete', 'queueId' => 'queue2', 'ver' => $q[1] ?? ''];
$ctl(['queues' => ['queue2' => ['slots' => [$S(4, '11:00')]] + $ctl()['queues']['queue2']] + $ctl()['queues']]); $web('p=queue', $del); $is('old window cannot delete', isset($ctl()['queues']['queue2']), true);
$h = $web('p=queue'); preg_match('/name="ver" value="([a-f0-9]{16})"><input type="hidden" name="queueId" value="queue2"/', $h, $q); $web('p=queue', ['ver' => $q[1] ?? ''] + $del); $is('fresh window deletes', isset($ctl()['queues']['queue2']), false);
foreach (['postw1', 'postw2', 'postw3'] as $k) { $ps = $ctl()['posts']; unset($ps[$k]); $ctl(['posts' => $ps]); }
// compose-05: النسخة (ب) والفاصل بعد خطأ
$h = $send(['content' => 'five', 'mode' => 'schedule', 'when' => '2020-01-01T10:00', 'ab_text' => 'five bee', 'ab_gap' => 36]); $is('B text and gap stay', [(bool)preg_match('/name="ab_text"[^>]*>five bee</', $h), (bool)preg_match('/name="ab_gap"[^>]*value="36"/', $h)], [true, true]);
// compose-09 و10: موعد بعيد أو غير موجود
$far = (new DateTime('+6 years', $tz))->format('Y-m-d\TH:i'); $y = (int)date('Y') + 1;
$h = $send(['content' => 'nine', 'mode' => 'schedule', 'when' => $day(3), 'extra_when' => [$far]]); $is('far extra date is refused', [$count('nine'), strpos($h, 'بعيد جدًّا') !== false], [0, true]);
$send(['content' => 'ten', 'mode' => 'schedule', 'when' => "$y-02-31T10:00"]); $send(['content' => 'ten', 'mode' => 'schedule', 'when' => $day(3), 'extra_when' => ["$y-02-31T10:00"]]); $is('31 February is refused', $count('ten'), 0);
$send(['content' => 'ten ok', 'mode' => 'schedule', 'when' => $day(3), 'extra_when' => [$day(5)]]); $is('real dates still work', $count('ten ok'), 2);
// compose-07: ترتيب النموذج هو ترتيب النشر
$km = array_map(function ($i) { return json_encode(['type' => 'image', 'url' => "https://media.example.com/$i.jpg"]); }, [1, 2, 3]);
$urls = function (string $t) use ($ctl) { foreach ($ctl()['posts'] as $p) if ($p['content'] === $t) return array_map(function ($m) { return basename($m['url']) . (count(array_intersect(['_k', '_o'], array_keys($m))) ? '!' : ''); }, $p['mediaItems'] ?? []); return null; };
$send(['content' => 'seven', 'keep_media' => $km, 'media_order' => ['k:https://media.example.com/3.jpg', 'k:https://media.example.com/1.jpg']]); $is('media order', $urls('seven'), ['3.jpg', '1.jpg', '2.jpg']);
$send(['content' => 'seven b', 'keep_media' => $km]); $is('no order sent, same as before', $urls('seven b'), ['1.jpg', '2.jpg', '3.jpg']);
// compose-06: زميل عدّل المنشور بعد فتحه
$pv = function (string $h) { return preg_match('/name="ver" value="([a-f0-9]{16})"/', $h, $m) ? $m[1] : ''; }; $mk('postsix', 'six', 'scheduled', 9);
[$t, $pn, $h] = $form('p=compose&edit=postsix'); $v = $pv($h); $e6 = ['_csrf' => $t, '_pn' => $pn, 'edit_id' => 'postsix', 'content' => 'six mine', 'accounts' => ['acc_fb1'], 'mode' => 'schedule', 'when' => $day(9), 'ver' => $v];
$ctl(['posts' => ['postsix' => ['content' => 'six theirs'] + $ctl()['posts']['postsix']] + $ctl()['posts']]); $h = $web('p=compose', $e6);
$is('their edit is kept and shown', [$ctl()['posts']['postsix']['content'], strpos($h, 'id="cp-clash"') !== false && strpos($h, 'six theirs') !== false, $pv($h) === $v], ['six theirs', true, true]);
$web('p=compose', $e6); $is('second save is refused too', $ctl()['posts']['postsix']['content'], 'six theirs');
preg_match("/elements\.force\.value='([a-f0-9]{16})'/", $h, $q); $web('p=compose', ['force' => $q[1] ?? ''] + $e6); $is('mine on purpose', $ctl()['posts']['postsix']['content'], 'six mine');
[$t, $pn, $h] = $form('p=compose&edit=postsix'); $web('p=compose', ['_csrf' => $t, '_pn' => $pn, 'ver' => $pv($h), 'content' => 'six again'] + $e6); $is('no false alarm', $ctl()['posts']['postsix']['content'], 'six again');
// posts-18 إلى 21: رسائل صريحة، واستبدال لا يتأثر بحالة الأحرف إلا بطلب
$eg = function (int $n) use ($web, $form) { [$t] = $form('p=compose&r=' . mt_rand()); return json_decode($web('p=posts', ['_csrf' => $t, 'action' => 'evergreen', 'id' => 'postq3', 'every' => $n]), true) ?: []; };
$is('gap under 7 days is refused', [$eg(3)['ok'] ?? null, strpos($eg(3)['error'] ?? '', '7') !== false], [false, true]);
$is('unknown action and nothing chosen', [isset($quick(['op' => 'zz', 'ids' => ['postq3']])['error']), isset($quick(['op' => 'resched', 'ids' => []])['error'])], [true, true]);
$ctl(['put' => '504']); $r = $quick(['op' => 'resched', 'ids' => ['postq3'], 'when' => $day(32)]); $m = (string)($r['failed']['postq3'] ?? ''); $is('cut is said plainly', [$m !== '', stripos($m, 'zernio') !== false || strpos($m, '504') !== false], [true, false]); $ctl(['put' => '']);
$mk('postq8', 'Big Sale and sale $1', 'scheduled', 6); $quick(['op' => 'replace', 'ids' => ['postq8'], 'find' => 'sale', 'repl' => '$1\\0', 'cs' => 1]); $x1 = $ctl()['posts']['postq8']['content']; $quick(['op' => 'replace', 'ids' => ['postq8'], 'find' => 'SALE', 'repl' => 'offer']); $is('replace, letter case', [$x1, $ctl()['posts']['postq8']['content']], ['Big Sale and $1\\0 $1', 'Big offer and $1\\0 $1']);
// posts-29 و30: القائمة لا تطلب الأعداد، و«عرض المزيد» رد جزئي
for ($i = 10; $i < 40; $i++) $mk('postp' . $i, 'page ' . $i, 'draft', 5); $ctl(['pg' => 1, 'seen' => []]); $h = $web('p=posts&view=list&refresh=1'); $is('list asks for no counts', array_values(array_filter($ctl()['seen'], function ($x) { return substr($x, -2) === '/1'; })), []);
$j = json_decode($web('p=posts&ajax=counts'), true); $is('counts come after', [$j['ok'] ?? null, $j['counts']['draft'] ?? 0], [true, count(array_filter($ctl()['posts'], function ($p) { return $p['status'] === 'draft' && $p['_key'] === 'k1'; }))]);
$nx = preg_match('/data-next="([^"]+)"/', $h, $m) ? html_entity_decode($m[1], ENT_QUOTES) : ''; $web('p=posts&view=cal'); // تقويم مفتوح في تبويب آخر لا يغيّر رد «عرض المزيد»
$c = curl_init($base . '/index.php?' . parse_url($nx, PHP_URL_QUERY) . '&part=1'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_HTTPHEADER => ['Accept-Encoding: gzip']]); $raw = (string)curl_exec($c); $sz = strlen($raw); $raw = (string)gzdecode($raw); $j = json_decode($raw, true); $is('more is a small reply', [substr_count($j['html'] ?? '', '<article') === count($j['posts'] ?? []) && count($j['posts'] ?? []) > 5, $sz < 20000, strpos($raw, '<html') === false], [true, true, true]); $ctl(['pg' => 0]);
// compose-13 و14: واتساب ليس وجهة نشر، والمتوقف يظهر برابط
$ctl(['accx' => [['_id' => 'acc_wa1', 'platform' => 'whatsapp', 'displayName' => 'WA'], ['_id' => 'acc_li9', 'platform' => 'linkedin', 'displayName' => 'Broken', 'needsReconnection' => true]]]); $web('p=ads&refresh=1');
$h = $form('p=compose&x=' . mt_rand())[2]; $is('only places to publish', [strpos($h, 'value="acc_wa1"') !== false, strpos($h, 'value="acc_li9"') !== false, substr_count($h, 'cp-acc-off"')], [false, false, 1]); $ctl(['accx' => []]);
// compose-03: اتصالان، يصل إلى أحدهما فقط
save_connector($db, $wid, 'zernio', ['api_key' => 'k2'], ['profile_id' => 'prof2']); $ctl(['fail' => ['', '422']]); $h = $send(['content' => 'three', 'accounts' => ['acc_fb1', 'acc_x2']]);
// طابور اتصال ثانٍ: التعديل يذهب إلى اتصاله لا إلى الأول
pub_queue_update(ZernioMulti::forWorkspace($wid), ['profileId' => 'prof2', 'queueId' => 'queue1', 'active' => false]); $is('queue edit goes to its own connection', $ctl()['qkey'] ?? '', 'k2');
$on = function (string $a) use ($h) { return (bool)preg_match('/name="accounts\[\]" value="' . $a . '"\s+checked/', $h); }; $is('only the failed account stays', [$on('acc_fb1'), $on('acc_x2'), $count('three')], [false, true, 1]);
// طلبان في اللحظة نفسها: من يحجز القفل أولًا وحده ينشئ
$pl = ['content' => 'same moment', 'platforms' => [['platform' => 'facebook', 'accountId' => 'acc_fb1']], 'publishNow' => true]; $c = app_config();
$o = make_pdo($c['db_host'], $c['db_name'], $c['db_user'], $c['db_pass'], (int)($c['db_port'] ?? 3306)); $lk = 'ps_' . substr(sha1($wid . ':new:' . ps_sig($pl)), 0, 40); $is('lock taken', (int)$o->query('SELECT GET_LOCK(' . $o->quote($lk) . ', 0)')->fetchColumn(), 1);
$code = 0; try { ps_create(new Zernio('k1'), $pl); } catch (ZernioException $e) { $code = (int)$e->status; } $is('second request waits', [$code, $count('same moment')], [409, 0]);
$o->query('SELECT RELEASE_LOCK(' . $o->quote($lk) . ')'); ps_create(new Zernio('k1'), $pl); $is('then posts once', $count('same moment'), 1);
/* منشور واحد على مفتاحي نشر: يظهر ويُعدَّل ويُحذف واحدًا */
$db->exec("DELETE FROM connectors WHERE workspace_id = $wid AND provider = 'zernio'"); save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']); save_connector($db, $wid, 'zernio', ['api_key' => 'k2'], ['profile_id' => 'prof2']);
$ctl(['posts' => [], 'fail' => [], 'hide' => 0, 'pg' => 0, 'put' => '', 'iso' => 1]); Zernio::$noCache = true; $mz = fn() => ZernioMulti::forWorkspace($wid);
$at = gmdate('Y-m-d\T09:00:00', time() + 3 * 86400); $pu = fn(string $x, array $more = []) => $more + ['content' => $x, 'scheduledFor' => $at, 'timezone' => 'Asia/Riyadh', 'isDraft' => false]; $fb = ['platform' => 'facebook', 'accountId' => 'acc_fb1']; $x2 = ['platform' => 'twitter', 'accountId' => 'acc_x2'];
$raw = function () use ($ctl) { $o = []; foreach ($ctl()['posts'] as $p) $o[$p['_key']][] = [$p['content'], $p['platforms'][0]['customContent'] ?? '', substr((string)($p['scheduledFor'] ?? ''), 0, 16)]; ksort($o); return $o; }; $u1 = gmdate('Y-m-d\T06:00', strtotime($at . 'Z'));
$id = (string)($mz()->createPost($pu('one', ['platforms' => [$fb, $x2]]))['post']['_id'] ?? ''); $li = $mz()->posts(['status' => 'scheduled'])['posts'];
$is('unified: one card for two keys', [count($li), array_column($li[0]['platforms'], 'platform'), $li[0]['_id']], [1, ['facebook', 'twitter'], $id]); $is('unified: opens with all accounts', count(pub_get_post($mz(), $id)['platforms']), 2);
pub_update_post($mz(), $id, $pu('two', ['platforms' => [$fb, $x2]])); $is('unified: edit reaches both', $raw(), ['k1' => [['two', '', $u1]], 'k2' => [['two', '', $u1]]]);
$dt = new DateTime(gmdate('Y-m-d\T10:00:00\Z', time() + 4 * 86400)); ps_reschedule($mz(), $id, $dt); $is('unified: new time on both', array_unique(array_merge(array_column($raw()['k1'], 2), array_column($raw()['k2'], 2))), [$dt->format('Y-m-d\TH:i')]);
pub_update_post($mz(), $id, $pu('two', ['platforms' => [$fb]])); $is('unified: removed account loses its part', $raw(), ['k1' => [['two', '', $u1]]]);
pub_update_post($mz(), $id, $pu('two', ['platforms' => [$fb, $x2]])); $is('unified: added back once', [count($raw()['k2']), count($mz()->posts([])['posts'])], [1, 1]);
pub_update_post($mz(), $id, $pu('swap', ['platforms' => [$x2]])); $is('unified: swap to the other key', $raw(), ['k2' => [['swap', '', $u1]]]);
$ctl(['posts' => []]); $id = (string)$mz()->createPost($pu('del', ['platforms' => [$fb, $x2]]))['post']['_id']; $mz()->deletePost($id); $is('unified: delete removes both', $ctl()['posts'], []);
/* الحالة المبلّغ عنها: منشوران مستقلان في الموعد نفسه، ثم اختيار الحساب الثاني عند التعديل */
$id = (string)$mz()->createPost($pu('long text', ['platforms' => [$fb]]))['post']['_id']; $mz()->createPost($pu('short x', ['platforms' => [$x2]])); $is('separate posts stay separate', count($mz()->posts([])['posts']), 2);
$tk = $csrf($h = $web('p=compose&edit=' . $id)); $ver = preg_match('/name="ver" value="([^"]*)"/', $h, $vm) ? $vm[1] : ''; $h = $web('p=compose&edit=' . $id, ['_csrf' => $tk, 'edit_id' => $id, 'content' => 'long text two', 'accounts' => ['acc_fb1', 'acc_x2'], 'mode' => 'schedule', 'when' => (new DateTime($u1, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(site_timezone()))->format('Y-m-d\TH:i'), '_pn' => bin2hex(random_bytes(8))]);
$is('compose: other key accepted, no repeat, its text kept', [$raw(), strpos($h, 'do not belong') !== false], [['k1' => [['long text two', '', $u1]], 'k2' => [['long text two', 'short x', $u1]]], false]);
$li = $mz()->posts([])['posts']; $is('then one card with both texts', [count($li), $li[0]['platforms'][1]['customContent'] ?? ''], [1, 'short x']);
$ctl(['fail' => ['422']]); $id2 = ''; $ctl(['posts' => []]); $ctl(['fail' => []]); $id2 = (string)$mz()->createPost($pu('part', ['platforms' => [$fb]]))['post']['_id']; $ctl(['fail' => ['422']]); $c1 = ''; try { pub_update_post($mz(), $id2, $pu('part 2', ['platforms' => [$fb, $x2]])); } catch (ZernioException $e) { $c1 = get_class($e); }
$is('partial failure is told', [$c1, count($raw()['k1'] ?? []), isset($raw()['k2'])], ['ZernioPartial', 1, false]); pub_update_post($mz(), $id2, $pu('part 2', ['platforms' => [$fb, $x2]])); $is('retry completes once', array_map('count', $raw()), ['k1' => 1, 'k2' => 1]);
pub_update_post($mz(), $id2, ['queuedFromProfile' => 'prof1', 'queueId' => 'queue1']); $ps = array_values($ctl()['posts']); $by = array_column($ps, null, '_key'); $is('queue: both parts take one time', [$by['k1']['scheduledFor'] === $by['k2']['scheduledFor'], $by['k1']['scheduledFor'] > $at, !empty($by['k1']['queuedFromProfile']), !empty($by['k2']['queuedFromProfile'])], [true, true, true, false]);
$ctl(['posts' => []]); $mz()->createPost($pu('cnt one', ['platforms' => [$fb, $x2]])); $mz()->createPost($pu('cnt two', ['platforms' => [$fb]])); $j = json_decode($web('p=posts&ajax=counts&refresh=1'), true); $is('a post on two connections counts once', array_sum($j['counts'] ?? []), 2);
$h = $web('p=posts'); $mz()->createPost($pu('cnt three', ['platforms' => [$fb]])); $web('p=posts&refresh=1'); $j = json_decode($web('p=posts&ajax=counts'), true); $is('the numbers match the list on screen', array_sum($j['counts'] ?? []), 3);
$six = array_map(function ($i) { return ['type' => 'image', 'url' => "https://cdn.example.com/m$i.jpg"]; }, range(1, 5)); $ctl(['posts' => []]);
$id5 = (string)$mz()->createPost($pu('five', ['platforms' => [$fb], 'mediaItems' => $six]))['post']['_id']; pub_update_post($mz(), $id5, $pu('five', ['platforms' => [$fb, $x2], 'mediaItems' => $six])); $by = array_column(array_values($ctl()['posts']), null, '_key');
$is('five images: X takes the first four, the others take all', [count($by['k2']['platforms'][0]['customMedia'] ?? []), $by['k2']['platforms'][0]['customMedia'][3]['url'] ?? '', isset($by['k1']['platforms'][0]['customMedia']), count($by['k1']['mediaItems'])], [4, 'https://cdn.example.com/m4.jpg', false, 5]);
pub_update_post($mz(), $id5, $pu('five', ['platforms' => [$fb, $x2], 'mediaItems' => array_slice($six, 1, 3)])); $by = array_column(array_values($ctl()['posts']), null, '_key'); $is('fewer images clear the cut', [isset($by['k2']['platforms'][0]['customMedia']), count($by['k2']['mediaItems'])], [false, 3]);
$is('five images are no longer refused for X', mcp_post_media_errors(array_fill(0, 5, 'image'), ['twitter', 'linkedin']), []);
$ctl(['posts' => [], 'iso' => 0]); Zernio::$noCache = false;
@unlink($jar); echo ($bad ? "$bad failed of $n\n" : "OK posts: $n checks\n"); exit($bad ? 1 : 0);
