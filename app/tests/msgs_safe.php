<?php
// لا رسالة ولا رد ولا حملة تصل مرتين حين ينقطع الاتصال أو يضغط اثنان معًا. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
require_once __DIR__ . '/ed_role.php';
foreach (['campaigns', 'ai', 'ai_jobs', 'messages'] as $f) if (is_file(__DIR__ . "/../$f.php")) require_once __DIR__ . "/../$f.php";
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
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Msgs', 1, 'approved', 'active', NOW())")->execute(); $wid = (int)$db->lastInsertId();
foreach ([1, 2] as $w) { // موظفان بجلستين
    $mail = "msgs$w." . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute(["Msg $w", $mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]);
    $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $db->lastInsertId()]);
    $run($req($w, 'p=pref&lang=ar')); $run($req($w, 'p=login', ['_csrf' => $csrf($run($req($w, 'p=login'))), 'email' => $mail, 'password' => 'Safe-pass-1']));
}
save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']);
$GLOBALS['__ws_override'] = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch();
foreach ([1, 2] as $w) $tok[$w] = $csrf($run($req($w, 'p=inbox'))); $is('both signed in', $tok[1] !== '' && $tok[2] !== '', true);
$show = function (array $l) { if (getenv('DBG')) foreach ($l as $h) echo preg_match_all('/data-flash=[^>]*>([^<]*)/u', $h, $m) ? implode(' | ', $m[1]) : mb_substr(strip_tags($h), 0, 200), "\n"; }; // DBG=1: رسائل الصفحة
$has = function (string $h, string $t): bool { return mb_strpos($h, $t) !== false; };
$log = function (string $k) use ($ctl) { return array_values(array_filter($ctl()['log'], function ($x) use ($k) { return strpos($x[0], $k) === 0; })); };
$zero = function (array $a = []) use ($ctl) { $ctl($a + ['gslow' => 0, 'unread' => [], 'many' => 6, 'gets' => [], 'msgs' => [], 'cm' => [], 'wf' => [], 'en' => [], 'fail' => [], 'hide' => 0, 'slow' => 0, 'log' => []]); };
$post = function (int $w, string $q, array $a, bool $aj = false) use ($req, &$tok) { return $req($w, $q, $a + ['_csrf' => $tok[$w]], $aj); };
$J = function (string $s) { return json_decode($s, true) ?: ['raw' => mb_substr($s, 0, 300)]; };
$gets = function (string $re) use ($ctl) { return count(preg_grep($re, $ctl()['gets'])); };
// التعليقات: منشورات X تظهر ولو كانت قراءة تعليقاتها غير مفعّلة، واختيار المنصات
$z = new Zernio('k1'); $z->freshen(); $zero(['xoff' => 1]); $h = $run($req(1, 'p=comments')); $is('X posts listed', [$has($h, 'X POST ONE'), $has($h, 'Spring offer'), $has($h, 'OTHER ACCOUNT'), $has($h, 'تعليقات X غير مفعّلة'), $has($h, 'class="cm-pf"')], [true, true, false, true, true]);
$h = $run($req(1, 'p=comments&pf=facebook')); $is('one platform', [$has($h, 'X POST ONE'), $has($h, 'Spring offer')], [false, true]); $h = $run($req(1, 'p=comments')); $is('choice is remembered', [$has($h, 'X POST ONE'), $has($h, 'Spring offer')], [false, true]);
$h = $run($req(1, 'p=comments&pf=facebook,twitter')); $is('two platforms', [$has($h, 'X POST ONE'), $has($h, 'Spring offer')], [true, true]); $h = $run($req(1, 'p=comments&pf=twitter')); $is('X only', [$has($h, 'X POST ONE'), $has($h, 'Spring offer')], [true, false]); $run($req(1, 'p=comments&pf=all'));
$h = $run($req(1, 'p=comments&post=1900000000000000001&a=acc_x1')); $is('an X post opens with the reason', [$has($h, 'قراءة تعليقات X غير مفعّلة'), $gets('#/comments/19#')], [true, 0]); $is('flip', [cm_pick_flip([], 'twitter', ['facebook', 'twitter']), cm_pick_flip(['twitter'], 'facebook', ['facebook', 'twitter']), cm_pick_flip(['twitter'], 'twitter', ['facebook', 'twitter'])], ['twitter', 'all', 'all']); $z->freshen(); $zero(['xoff' => 0]);
// inbox-13 وcomments-06: الاسم الأول
foreach (['عبد الرحمن العتيبي' => 'عبد الرحمن', 'عبدالله سالم' => 'عبدالله', 'أبو محمد' => 'أبو محمد', 'أم عبد الله' => 'أم عبد الله', 'د. سارة أحمد' => 'سارة', 'د.سارة' => 'سارة', 'م. أبو بكر' => 'أبو بكر', 'المهندس خالد' => 'خالد', 'Dr. Abdul Aziz' => 'Abdul Aziz', 'Drew Hall' => 'Drew', 'آل ثاني' => 'آل ثاني', 'أمل حسن' => 'أمل', 'د.' => '', '' => '', 'محمد' => 'محمد'] as $a => $b) $is("first name of $a", first_name((string)$a), $b);
$is('name in text', [name_fill("مرحبًا {name}، عرض\nجديد", ''), name_fill('أهلًا {الاسم}!', 'عبد الله علي'), name_fill('a  b , c', 'x')], ["مرحبًا، عرض\nجديد", 'أهلًا عبد الله!', 'a  b , c']);
// السرعة. inbox-10: صفحات العضو لا تنتظر رسالته
 $uc = function (string $id, string $a = 'acc_fb1') { return "p=inbox&c=$id&a=$a"; };
$sd = function (string $id, string $t, string $sid, array $x = []) use ($post, $uc) { return $post(1, $uc($id), $x + ['action' => 'send', 'platform' => 'facebook', 'message' => $t, 'sid' => $sid, 'seen' => '0']); };
$zero(['slow' => 3000]); $c1 = $sd('conv21', 'slow one', 's1'); $c2 = $req(1, 'p=account'); $mh = curl_multi_init(); curl_multi_add_handle($mh, $c1); $t0 = microtime(true); $c2t = null; $added = false;
do { curl_multi_exec($mh, $on); curl_multi_select($mh, 0.05); if (!$added && microtime(true) - $t0 > 0.7) { curl_multi_add_handle($mh, $c2); $added = true; $on = 1; } } while ($on || !$added);
$is('another page opens while a message is on its way', [curl_getinfo($c2, CURLINFO_HTTP_CODE), curl_getinfo($c2, CURLINFO_TOTAL_TIME) < 1.5, curl_getinfo($c1, CURLINFO_TOTAL_TIME) > 2.9], [200, true, true]);
$zero(['slow' => 1200]); $h = $both([$sd('conv22', 'first of two', 't1'), $sd('conv22', 'second of two', 't2')]); $is('two quick messages from one person both go out', [count($ctl()['msgs']['conv22'] ?? []), $has(implode($h), 'يُرسل زميل ردًا'), $has(implode($h), 'رد آخر')], [2, false, false]);
$zero(['fail' => ['422']]); $h = $run($sd('conv23', 'rejected', 'u1')); $is('an error is still shown', $has($h, 'data-flash="error"'), true);
// inbox-11 و28: القراءة لا تُبطل المحفوظ، والتصنيفات محفوظة
$z = new Zernio('k1'); $z->freshen(); $zero(['unread' => ['conv5']]); $h = $run($req(1, $uc('conv5'))); $is('labels shown', $has($h, 'LABEL7'), true); usleep(300000); $is('marked read once', $log('read'), [['read conv5', '', '']]);
$g = [$gets('#/labels$#'), $gets('#/v1/accounts$#')]; $h = $run($req(1, $uc('conv5'))); $is('labels and accounts are not read again', [$gets('#/labels$#'), $gets('#/v1/accounts$#')], $g); $is('but the list is, and shows no unread', [$gets('#/conversations$#'), preg_match('/data-key="conv5\|[^>]*data-unread="1"/', $h)], [2, 0]);
$best = 9; for ($i = 0; $i < 3 && $best >= 2.4; $i++) { $z->freshen(); $zero(['gslow' => 500]); $t0 = microtime(true); $run($req(1, $uc('conv6'))); $best = min($best, microtime(true) - $t0); } // الخادم الوهمي قد يجمع طلبين على عامل واحد
$is('messages and labels come together', [$best < 2.4, $gets('#conv6/(labels|messages)$|/v1/inbox/labels$#')], [true, 3]);
// inbox-27
$z->freshen(); $zero(); $run($req(1, $uc('convwa', 'acc_wa1'))); $z->freshen(); $run($req(1, $uc('convwa', 'acc_wa1'))); $is('sandbox number asked once', $gets('#sandbox#'), 1);
// inbox-26: دورة التحديث
$pl = function (string $q, string $tag) use ($req) { $c = $req(1, $q); curl_setopt_array($c, [CURLOPT_HTTPHEADER => ['X-Requested-With: fetch', 'X-Live-Poll: ' . $tag], CURLOPT_HEADER => true]); $r = (string)curl_exec($c); $n = curl_getinfo($c, CURLINFO_HEADER_SIZE); return [curl_getinfo($c, CURLINFO_HTTP_CODE), preg_match('/^X-Live-Tag: (\w+)/mi', substr($r, 0, $n), $m) ? $m[1] : '', substr($r, $n)]; };
$zero(); $z->freshen(); $full = strlen($run($req(1, $uc('conv7')))); $p1 = $pl($uc('conv7'), '0'); $is('poll sends the list and thread only', [$p1[0], strlen($p1[2]) < $full / 2, $has($p1[2], 'data-key="conv7|'), $has($p1[2], 'id="thread"'), $has($p1[2], 'data-seen'), $has($p1[2], '<nav')], [200, true, true, true, true, false]);
$p2 = $pl($uc('conv7'), $p1[1]); $is('nothing new, nothing sent', [$p2[0], $p2[2]], [204, '']); $ctl(['msgs' => ['conv7' => [['id' => 'z1', 'direction' => 'incoming', 'message' => 'NEWS', 'createdAt' => gmdate('c')]]]]); $z->freshen(); $p3 = $pl($uc('conv7'), $p1[1]); $is('a new message comes', [$p3[0], $has($p3[2], 'NEWS')], [200, true]);
$z->freshen(); $p4 = $pl('p=comments&post=fbpost1&a=acc_fb1', '0'); $is('comments poll too', [$p4[0], $has($p4[2], 'text 6'), $pl('p=comments&post=fbpost1&a=acc_fb1', $p4[1])[0]], [200, true, 204]);
// comments-07 و10
$z->freshen(); $zero(['many' => 100]); $h = $run($req(1, 'p=comments&post=fbpost1&a=acc_fb1')); $is('a hundred comments under 300 KB', [$has($h, 'text 100'), strlen($h) < 300000], [true, true]); echo 'post page ', round(strlen($h) / 1000), " KB, inbox $full, poll ", strlen($p1[2]), "\n"; $is('icon drawn once and used', [substr_count($h, 'id="pi-facebook"'), substr_count($h, '#pi-facebook') > 50], [1, true]);
$z->freshen(); $zero(); $fa = function (array $x = []) use ($run, $post, $J) { return $J($run($post(1, 'p=comments', ['action' => 'c_fans'] + $x, true))); }; $f1 = $fa(); $z->freshen(); $ctl(['gets' => []]); $f2 = $fa(); $is('fans kept for ten minutes', [$f1['ok'] ?? $f1, $f2 === $f1, $gets('#comments#'), !empty($f1['at'])], [true, true, 0, true]); $fa(['fresh' => 1]); $is('refresh asks again', $gets('#comments#') > 0, true);
// inbox-02: رد وصل وضاع تأكيده
$in = function (array $a) { return $a + ['action' => 'send', 'conversation_id' => 'conv1', 'account_id' => 'acc_fb1', 'platform' => 'facebook', 'c' => 'conv1', 'a' => 'acc_fb1']; };
$sent = function (string $c, string $t) use ($ctl) { return count(array_filter($ctl()['msgs'][$c] ?? [], function ($x) use ($t) { return $x['message'] === $t; })); };
$zero(['fail' => ['504']]); $h = $run($post(1, 'p=inbox&c=conv1&a=acc_fb1', $in(['message' => 'one', 'sid' => 's1']))); $is('504 says maybe', $has($h, 'وربما وصلت الرسالة'), true); $is('first send', $sent('conv1', 'one'), 1);
$run($post(1, 'p=inbox&c=conv1&a=acc_fb1', $in(['message' => 'one', 'sid' => 's1']))); $is('second press, one message', $sent('conv1', 'one'), 1);
$run($post(1, 'p=inbox&c=conv1&a=acc_fb1', $in(['message' => 'one', 'sid' => 's2']))); $is('typed again on purpose', $sent('conv1', 'one'), 2);
$ctl(['fail' => ['none504']]); $run($post(1, 'p=inbox&c=conv1&a=acc_fb1', $in(['message' => 'two', 'sid' => 's3']))); $run($post(1, 'p=inbox&c=conv1&a=acc_fb1', $in(['message' => 'two', 'sid' => 's3']))); $is('never arrived, second press sends', $sent('conv1', 'two'), 1);
$k = $log('messages'); $is('same key on both tries', [end($k)[2] !== '', end($k)[2] === prev($k)[2]], [true, true]);
$ctl(['fail' => ['422']]); $h = $run($post(1, 'p=inbox&c=conv1&a=acc_fb1', $in(['message' => 'three', 'sid' => 's4']))); $is('refused is not maybe', $has($h, 'وربما وصلت الرسالة'), false); $run($post(1, 'p=inbox&c=conv1&a=acc_fb1', $in(['message' => 'three', 'sid' => 's4']))); $is('refused then sent', $sent('conv1', 'three'), 1);
// inbox-09: رد زميل بعد فتح الصفحة
$old = gmdate('Y-m-d\TH:i:s.000\Z', time() - 300); $zero(['msgs' => ['conv3' => [['id' => 'o1', 'direction' => 'outgoing', 'message' => 'before', 'createdAt' => $old]]]]);
$see = function (int $w) use ($run, $req) { return preg_match('/name="seen" value="(\d+)"/', $run($req($w, 'p=inbox&c=conv3&a=acc_fb1')), $m) ? $m[1] : ''; }; $s1 = $see(1); $is('page knows the last reply', (int)$s1, strtotime($old));
$i3 = function (array $a) { return $a + ['action' => 'send', 'platform' => 'facebook']; }; $u3 = 'p=inbox&c=conv3&a=acc_fb1';
$run($post(1, $u3, $i3(['message' => 'from one', 'sid' => 'q1', 'seen' => $s1]))); $h = $run($post(2, $u3, $i3(['message' => 'from two', 'sid' => 'q2', 'seen' => $s1]))); $is('the second person is told', [$sent('conv3', 'from one'), $sent('conv3', 'from two'), $has($h, 'أُرسل رد آخر إلى هذا العميل')], [1, 0, true]);
$run($post(2, $u3, $i3(['message' => 'from two', 'sid' => 'q2', 'seen' => $see(2)]))); $is('and may still send', $sent('conv3', 'from two'), 1);
$run($post(2, $u3, $i3(['message' => 'two more', 'sid' => 'q3', 'seen' => (string)strtotime($old), 'x' => 1]))); $is('one still counts for the stale page', $sent('conv3', 'two more'), 0);
$zero(); foreach (['a', 'b'] as $x) $run($post(1, $u3, $i3(['message' => "mine $x", 'sid' => "w$x", 'seen' => '0']))); $is('own messages never warn', [$sent('conv3', 'mine a'), $sent('conv3', 'mine b')], [1, 1]);
$zero(['slow' => 1500]); $h = implode(' ', $both([$post(1, $u3, $i3(['message' => 'at once 1', 'sid' => 'e1', 'seen' => '0'])), $post(2, $u3, $i3(['message' => 'at once 2', 'sid' => 'e2', 'seen' => '0']))])); $is('same moment, one goes out', count($ctl()['msgs']['conv3'] ?? []), 1);
// inbox-07 و08
$zero(['fail' => ['504']]); $pr = ['action' => 'private_reply', 'post_id' => 'fbpost1', 'comment_id' => 'cm1', 'account_id' => 'acc_fb1', 'message' => 'priv']; $run($post(1, 'p=inbox&post=fbpost1&a=acc_fb1', $pr)); $is('private maybe', count($log('private')), 1);
$zero(['slow' => 1500]); $both([$post(1, 'p=inbox&post=fbpost1&a=acc_fb1', ['message' => 'privb'] + $pr), $post(2, 'p=inbox&post=fbpost1&a=acc_fb1', ['message' => 'privb'] + $pr)]); $is('private by two people', count($log('private')), 1);
$zero(['slow' => 1500]); $ac = $in(['message' => 'welcome']); $ac['action'] = 'accept'; $both([$post(1, 'p=inbox&c=conv1&a=acc_fb1', $ac), $post(2, 'p=inbox&c=conv1&a=acc_fb1', $ac)]); $is('accept by two people', count($log('accept')), 1);
// comments-01، 03، 04
$cm = function (array $a) { return $a + ['action' => 'c_reply', 'post_id' => 'fbpost1', 'account_id' => 'acc_fb1', 'post' => 'fbpost1', 'a' => 'acc_fb1', 'message' => 'thanks']; };
$rep = function (string $c) use ($ctl) { return count($ctl()['cm'][$c] ?? []); };
$zero(['fail' => ['504']]); $r = $J($run($post(1, 'p=comments&post=fbpost1&a=acc_fb1', $cm(['ids' => ['cm1']]), true))); $is('bulk maybe', [$r['ok'] ?? null, $r['unsure'] ?? null], [true, true]); $r = $J($run($post(1, 'p=comments&post=fbpost1&a=acc_fb1', $cm(['ids' => ['cm1']]), true))); $is('bulk again, one reply', [$rep('cm1'), $r['skip'] ?? null], [1, 'answered']);
$zero(['slow' => 1500]); $db->exec('DELETE FROM mi_cache'); $r = array_map($J, $both([$post(1, 'p=comments&post=fbpost1&a=acc_fb1', $cm(['ids' => ['cm2']]), true), $post(2, 'p=comments&post=fbpost1&a=acc_fb1', $cm(['ids' => ['cm2']]), true)])); $is('two people, one reply', [$rep('cm2'), count(array_filter($r, function ($x) { return !empty($x['skip']); }))], [1, 1]);
$zero(['cm' => ['cm3' => [['id' => 'r9', 'message' => 'from the app', 'createdTime' => gmdate('c'), 'from' => ['isOwner' => true]]]]]); $db->exec('DELETE FROM mi_cache'); $r = $J($run($post(1, 'p=comments&post=fbpost1&a=acc_fb1', $cm(['ids' => ['cm3']]), true))); $is('answered elsewhere is skipped', [$rep('cm3'), $r['skip'] ?? null], [1, 'answered']);
$r = $J($run($post(1, 'p=comments&post=fbpost1&a=acc_fb1', $cm(['ids' => ['cm3'], 'again' => 1]), true))); $is('unless asked for', [$rep('cm3'), $r['ok'] ?? null, $r['skip'] ?? null], [2, true, null]);
// comments-02
$zero(['fail' => ['504']]); $one = ['action' => 'reply', 'post_id' => 'fbpost1', 'account_id' => 'acc_fb1', 'post' => 'fbpost1', 'a' => 'acc_fb1', 'comment_id' => 'cm4', 'message' => 'single', 'sid' => 'z1']; $h = $run($post(1, 'p=comments&post=fbpost1&a=acc_fb1', $one)); $is('reply maybe', $has($h, 'وربما نُشر الرد'), true); $run($post(1, 'p=comments&post=fbpost1&a=acc_fb1', $one)); $is('reply once', $rep('cm4'), 1);
// comments-05
$zero(); $c5 = ['comment_id' => 'cm5', 'seen' => '0'] + $one; $run($post(1, 'p=comments&post=fbpost1&a=acc_fb1', ['message' => 'by one', 'sid' => 'y1'] + $c5)); $h = $run($post(2, 'p=comments&post=fbpost1&a=acc_fb1', ['message' => 'by two', 'sid' => 'y2'] + $c5)); $is('the second reply is asked about', [$rep('cm5'), $has($h, 'نُشر رد آخر من الصفحة')], [1, true]);
$run($post(2, 'p=comments&post=fbpost1&a=acc_fb1', ['message' => 'by two', 'sid' => 'y2', 'seen' => (string)(time() + 5)] + $c5)); $is('then it goes', $rep('cm5'), 2);
// inbox-04 و05 و20
$zero(); $ca = ['action' => 'camp_create', 'message' => 'offer', 'mode' => 'selected', 'items' => ['conv1|acc_fb1', 'conv2|acc_fb1'], 'per_minute' => 40];
$cn = function () use ($db, $wid) { return (int)$db->query("SELECT COUNT(*) FROM msg_campaigns WHERE workspace_id = $wid")->fetchColumn(); };
$r = array_map($J, $both([$post(1, 'p=inbox', $ca, true), $post(2, 'p=inbox', $ca, true)])); $is('two presses, one campaign', [$cn(), count(array_filter($r, function ($x) { return !empty($x['error']); }))], [1, 1]); if ($cn() !== 1) print_r($r);
$r = $J($run($post(2, 'p=inbox', $ca, true))); $is('same text is asked about', [!empty($r['ask']), (int)($r['twin'] ?? 0) > 0], [true, true]); $r = $J($run($post(2, 'p=inbox', $ca + ['overlap' => 1, 'again' => $r['twin'] ?? 0], true))); $is('made on purpose', [$cn(), $r['ok'] ?? null], [2, true]);
$db->exec("DELETE FROM msg_campaigns WHERE workspace_id = $wid");
$mk = function (string $t, int $c) use ($wid) { return camp_create($wid, $t, $t, array_map(function ($i) { return ['conv' . $i, 'acc_fb1', 'P ' . $i, 'facebook', '']; }, range(1, $c)), false, 60); };
$st = function (int $id) use ($db) { return $db->query("SELECT status FROM msg_campaign_items WHERE campaign_id = $id ORDER BY id")->fetchAll(PDO::FETCH_COLUMN); };
$zero(['fail' => ['', '504']]); $id = $mk('cc', 3); camp_tick($wid, 5); $is('lost answer is unsure', $st($id), ['sent', 'unsure', 'sent']); $c = camp_list($wid)[0]; $is('and is counted', [(int)$c['unsure'], (int)$c['failed'], camp_public($c)['left'], camp_public($c)['unsure']], [1, 0, 0, 1]);
camp_tick($wid, 5); $is('never sent again by itself', [$sent('conv2', 'cc'), camp_get($wid, $id)['status']], [1, 'done']);
$r = $J($run($post(1, 'p=inbox', ['action' => 'camp_ctl', 'id' => $id, 'op' => 'retry'], true))); $is('retry accepted', $r['ok'] ?? null, true); camp_tick($wid, 5); $is('retry finds it delivered', [$sent('conv2', 'cc'), $st($id)], [1, ['sent', 'sent', 'sent']]);
$ctl(['fail' => ['none504']]); $id = $mk('dd', 1); camp_tick($wid, 5); $run($post(1, 'p=inbox', ['action' => 'camp_ctl', 'id' => $id, 'op' => 'retry'], true)); camp_tick($wid, 5); $is('retry sends what never left', [$sent('conv1', 'dd'), $st($id)], [1, ['sent']]);
$id = $mk('ee', 1); $db->exec("UPDATE msg_campaign_items SET status = 'sending', sent_at = UTC_TIMESTAMP() - INTERVAL 11 MINUTE WHERE campaign_id = $id"); camp_tick($wid, 5); $is('stuck is not resent', [$sent('conv1', 'ee'), $st($id)], [0, ['unsure']]);
$ctl(['fail' => array_fill(0, 8, 'none504')]); $id = $mk('ff', 8); camp_tick($wid, 20); $is('five in a row pause it', [camp_get($wid, $id)['status'], count(array_keys($st($id), 'unsure'))], ['paused', 5]);
// inbox-14: محادثة لا تظهر في صفحات الخدمة الأولى
$zero(); $far = ['message' => 'مرحبًا {name}، عرض', 'items' => ['conv99|acc_fb1'], 'names' => json_encode(['conv99' => 'عبد الرحمن العتيبي'])] + $ca; $r = $J($run($post(1, 'p=inbox', $far, true))); $is('old conversation taken', $r['ok'] ?? $r, true); $is('with its platform', $db->query("SELECT platform FROM msg_campaign_items WHERE conv_id = 'conv99'")->fetchColumn(), 'facebook'); camp_tick($wid, 5); $is('and its name', $sent('conv99', 'مرحبًا عبد الرحمن، عرض'), 1);
// workflows-01 و02
$wf = ['action' => 'create', 'account_id' => 'acc_fb1', 'name' => 'Hello', 'text' => 'hi there', 'keywords' => 'hi', 'match_type' => 'contains'];
$zero(['slow' => 1500]); $both([$post(1, 'p=workflows', $wf), $post(2, 'p=workflows', $wf)]); $is('two presses, one workflow', count($ctl()['wf']), 1);
$zero(['fail' => ['504']]); $wf['name'] = 'Hello 2'; $h = $run($post(1, 'p=workflows', $wf)); $is('workflow maybe', $has($h, 'وربما حُفظت المحادثة'), true); $h = $run($post(1, 'p=workflows', $wf)); $is('one workflow', [count($ctl()['wf']), $has($h, 'أُنشئت هذه المحادثة من قبل')], [1, true]);
// workflows-04
$zero(); $wf['name'] = 'Hello 3'; $run($post(1, 'p=workflows', ['text' => 'أهلًا {name} و{{name}} و{{contact.name}}'] + $wf)); $is('name becomes the supported variable', $has(json_encode($ctl()['wf'], JSON_UNESCAPED_UNICODE), 'أهلًا {{contact.name}} و{{contact.name}} و{{contact.name}}'), true);
// automations-01
$rules = function () use ($db, $wid) { return count(json_decode((string)$db->query("SELECT value FROM settings WHERE name = 'acr_$wid'")->fetchColumn(), true) ?: []); };
$zero(); $au = ['action' => 'create', 'targets' => ['comment'], 'account_ids' => ['acc_fb1'], 'name' => 'Rule', 'keywords' => 'price', 'match_mode' => 'contains', 'reply_mode' => 'fixed', 'comment_reply' => 'see dm', 'dm_mode' => 'fixed', 'dm_message' => 'hello', 'send_mode' => 'send', 'is_active' => 1];
$show($both([$post(1, 'p=automations', $au), $post(2, 'p=automations', $au)])); $is('two presses, one rule', $rules(), 1); $run($post(1, 'p=automations', ['keywords' => 'cost'] + $au)); $is('other words are another rule', $rules(), 2);
// automations-03: الرد الآلي المنقطع لا يُعاد وحده، والمرفوض يُعاد
$rule = function (string $id, string $kw, string $trig) use ($wid) { save_setting('acr_' . $wid, json_encode([['id' => $id, 'name' => $id, 'on' => 1, 'trig' => $trig, 'acc' => 'acc_fb1', 'plat' => 'facebook', 'post' => '', 'kw' => [$kw], 'match' => 'contains', 'mode' => 'fixed', 'reply' => 'auto ' . $kw, 'dmode' => $trig === 'dm' ? 'fixed' : 'none', 'dtext' => 'auto ' . $kw, 'since' => time() - 3600, 'n' => 0, 'log' => []]])); };
save_setting('ai_human_' . $wid, '{}'); $z = new Zernio('k1'); $zero(['fail' => ['504']]); $rule('ai_a', 'text 5', 'comment'); acr_tick($wid, $z); $ctl(['hide' => 1]); acr_tick($wid, $z); $is('automatic reply once', [$rep('cm5'), count($log('comment'))], [1, 1]);
$is('log says not confirmed', acr_all($wid)[0]['log'][0]['st'] ?? (acr_all($wid)[0]['log'][0]['s'] ?? json_encode(acr_all($wid)[0]['log'][0] ?? null)), 'unsure');
$zero(['fail' => ['422']]); $rule('ai_b', 'text 6', 'comment'); acr_tick($wid, $z); acr_tick($wid, $z); $is('refused automatic reply is tried again', [$rep('cm6'), count($log('comment'))], [1, 2]);
// automations-07
$zero(); $rule('ai_n', 'text 4', 'comment'); save_setting('acr_' . $wid, json_encode([['reply' => 'شكرًا {name}!'] + acr_all($wid)[0]])); acr_tick($wid, $z); $is('name in a fixed reply', $ctl()['cm']['cm4'][0]['message'] ?? '', 'شكرًا Person!');
// اقتراح وافق عليه عضو
$sug = function (string $id, array $x) use ($wid) { save_setting('acr_sug_' . $wid, json_encode([$x + ['id' => $id, 'rule' => 'ai_a', 'name' => 'R', 'plat' => 'facebook', 'at' => time(), 'acc' => 'acc_fb1', 'who' => 'P', 'contact' => 'P', 'in' => 'hi', 'post' => 'fbpost1', 'key' => $id]])); };
$zero(['fail' => ['504']]); $sug('sug1', ['kind' => 'cm', 'cid' => 'cm1', 'rt' => 'ok', 'dt' => '']); $er = acr_sug_send($wid, $z, 'sug1', 'ok', ''); $is('suggestion maybe', [$has($er, 'وربما نُشر الرد'), count(acr_sug_all($wid))], [true, 1]); acr_sug_send($wid, $z, 'sug1', 'ok', ''); $is('suggestion once', $rep('cm1'), 1);
$zero(['fail' => ['none504']]); $sug('sug2', ['kind' => 'dm', 'conv' => 'conv7', 'rt' => 'dmtext', 'dt' => '']); acr_sug_send($wid, $z, 'sug2', 'dmtext', ''); $er = acr_sug_send($wid, $z, 'sug2', 'dmtext', ''); $is('suggestion that never left is sent', [$sent('conv7', 'dmtext'), $er], [1, '']);
// مسودة المساعد
$dr = function () use ($wid) { save_setting('ai_drafts_' . $wid, json_encode(['conv8' => ['text' => 'draft', 'acc' => 'acc_fb1', 'who' => 'P', 'platform' => 'facebook', 'in' => 'hi', 't' => time()]])); }; $dp = ['action' => 'agent_draft', 'id' => 'conv8', 'do' => 'send', 'text' => 'draft'];
$zero(['fail' => ['504']]); $dr(); $r = $J($run($post(1, 'p=assistant', $dp, true))); $is('draft maybe', $has((string)($r['error'] ?? json_encode($r)), 'وربما وصلت الرسالة'), true); $r = $J($run($post(1, 'p=assistant', $dp, true))); $is('draft once', [$sent('conv8', 'draft'), $r['ok'] ?? null], [1, true]);
// sequences-02
$once = function (int $w) use ($run, $req) { return preg_match('/name="once" value="(\w+)"/', $run($req($w, 'p=sequences&id=seq00001')), $m) ? $m[1] : ''; };
$zero(['slow' => 1500]); $en = ['action' => 'enroll', 'id' => 'seq00001', 'was' => 'active', 'contacts' => ['contact1', 'contact2']]; $show($both([$post(1, 'p=sequences&id=seq00001', $en + ['once' => $once(1)]), $post(2, 'p=sequences&id=seq00001', $en + ['once' => $once(2)])])); $is('enrolled once', $ctl()['en'], ['contact1', 'contact2']);
// sequences-03 و05 و06، broadcasts-04 و05
$sq = 'p=sequences&id=seqbig01'; $onceB = function () use ($run, $req, &$sq) { return preg_match('/name="once" value="(\w+)"/', $run($req(1, $sq)), $m) ? $m[1] : ''; }; $ids = function (string $h): array { return array_column(json_decode($h, true)['c'] ?? [], 3, 0); };
$z->freshen(); $zero(['ens' => 250, 'cts' => 700]); $h = $run($req(1, $sq)); $is('seq opens light', [substr_count($h, 'class="en '), $gets('#/enrollments$#'), $gets('#/v1/contacts$#'), $has($h, 'id="en-more"')], [100, 1, 0, true]);
$ct = $ids($run($req(1, $sq . '&part=ct&q=p+10', null, true))); $is('ended offered, live hidden', [$ct['contact10'] ?? null, $ct['contact105'] ?? null, isset($ct['contact101']), $ct['contact10'] ?? null], [1, 1, false, 1]);
$is('digits reach page 4', $ids($run($req(1, $sq . '&part=ct&q=966500000690', null, true))), ['contact690' => 0]);
$p = $J($run($req(1, $sq . '&part=en&s=completed', null, true))); $is('status page', [$p['n'], $p['next'], substr_count($p['h'], 'data-s="completed"')], [25, 0, 25]);
$p = $J($run($req(1, $sq . '&part=en&skip=200', null, true))); $is('last page', [$p['n'], $p['next']], [50, 0]);
$p = $J($run($req(1, $sq . '&part=en&q=P+249', null, true))); $is('search beyond first page', [$p['n'], strpos($p['h'], 'contact249') > 0], [1, true]);
$is('reach from all', $J($run($req(1, $sq . '&part=rc', null, true)))['r'], [100, 10]);
$f = ['action' => 'enroll', 'id' => 'seqbig01', 'was' => 'active', 'contacts' => ['contact10', 'contact20', 'contact1', 'contact300']];
$run($post(1, $sq, $f + ['once' => $onceB(), 'again' => ['contact10', 'contact1']])); $is('only chosen ended person again', $ctl()['en'], ['contact10', 'contact300']);
$zero(['ens' => 250, 'cts' => 700, 'deny' => 1]); $sq = 'p=sequences&id=seqbig02'; $f['id'] = 'seqbig02'; $h = $run($post(1, $sq, ['contacts' => ['contact20'], 'again' => ['contact20'], 'once' => $onceB()] + $f)); $is('refused re-enrol is said', [$has($h, 'لم تقبل خدمة واتساب إعادة تسجيل 1'), $has($h, 'سُجّل 0')], [true, false]);
$zero(['ens' => 0, 'cts' => 0, 'deny' => 0]); $mkS = function (array $st) use ($run, $post, $req) { $o = preg_match('/name="once" value="(\w+)"/', $run($req(1, 'p=sequences&new=1')), $m) ? $m[1] : ''; return $run($post(1, 'p=sequences', ['action' => 'create', 'name' => 'T', 'once' => $o, 'steps' => $st])); };
foreach (['-5', '99999999', '', '1.5', '600000'] as $d) { $h = $mkS([['on' => 1, 'template' => 'tpl|ar', 'delay' => '0', 'unit' => 'm'], ['on' => 1, 'template' => 'tpl|ar', 'delay' => $d, 'unit' => 'm']]); $is("delay '$d' refused", $has($h, 'مدة الخطوة 2 غير صحيحة'), true); }
$zero(['bcl' => 130]); $h = $run($req(1, 'p=broadcasts')); $is('own number campaigns found', [$has($h, 'Camp 71<') || $has($h, 'Camp 71 '), $has($h, 'Camp 70 '), $has($h, 'Camp 120 '), $has($h, 'Camp 121 ')], [true, false, true, false]);
$is('next starts where it stopped', preg_match('/skip=(\d+)/', $h, $m) ? $m[1] : '', '120'); $h = $run($req(1, 'p=broadcasts&skip=120&back=0')); $is('second page', [$has($h, 'Camp 121 '), $has($h, 'Camp 130 '), $has($h, 'Camp 120 ')], [true, true, false]);
$z->freshen(); $zero(['bcl' => 0, 'cts' => 700]); $h = $run($req(1, 'p=broadcasts&new=1')); $is('contacts pages once', [$gets('#/v1/contacts$#'), $has($h, '"contact700"'), $has($h, 'value="odd"')], [4, true, true]); $zero(['cts' => 0]);
// broadcasts-02 و03
$bc = function (string $id) { return ['_id' => $id, 'name' => 'B', 'status' => 'draft', 'accountId' => 'acc_wa1', 'profileId' => 'prof1', 'platform' => 'whatsapp', 'recipientCount' => 3, 'createdAt' => gmdate('c'), 'template' => ['name' => 'tpl', 'language' => 'ar']]; };
$go = ['action' => 'send', 'confirm' => 1, 'expected' => 3];
$zero(['bc' => ['bcast001' => $bc('bcast001')]]); wa_send_claim('bcast001'); $h = $run($post(1, 'p=broadcasts', ['action' => 'delete', 'id' => 'bcast001'])); $is('not deleted while sending', [isset($ctl()['bc']['bcast001']), $has($h, 'فلا يمكن حذفها')], [true, true]); wa_send_release('bcast001');
$ctl(['fail' => ['none504']]); $h = $run($post(1, 'p=broadcasts', $go + ['id' => 'bcast001'])); $is('broadcast maybe', $has($h, 'وربما بدأ فعلًا'), true); wa_send_release('bcast001'); // كأن 15 دقيقة مرّت
$h = $run($post(2, 'p=broadcasts', $go + ['id' => 'bcast001'])); $is('needs a clear yes', [count($log('bc send')), $has($h, 'أكّد أنك راجعت ذلك'), $has($h, 'name="sure"')], [1, true, true]);
$s = $ctl(); $s['bc']['bcast001']['out'] = 'sent'; $ctl(['bc' => $s['bc']]); $run($post(2, 'p=broadcasts', $go + ['id' => 'bcast001', 'sure' => 1])); $is('messages left, never again', count($log('bc send')), 1);
$s['bc']['bcast001']['out'] = 'pending'; $ctl(['bc' => $s['bc']]); $run($post(2, 'p=broadcasts', $go + ['id' => 'bcast001', 'sure' => 1])); $is('after a clear yes', [count($log('bc send')), $ctl()['bc']['bcast001']['status']], [2, 'sending']);
// inbox-12: الفلاتر تصل إلى المحادثات الأقدم من أحدث 30
$me1 = (int)$db->query("SELECT user_id FROM workspace_users WHERE workspace_id = $wid ORDER BY user_id LIMIT 1")->fetchColumn(); $ids = function (string $h): array { preg_match_all('/data-key="(conv\d+)\|/', $h, $m); return $m[1]; }; $lists = function () use ($log) { return array_column($log('list'), 0); };
conv_meta_set($wid, 'conv140', ['assignee_id' => $me1]); conv_meta_set($wid, 'conv35', ['state' => 'closed']);
$zero(['convs' => 450, 'unread' => ['conv5', 'conv333']]); $h = $run($req(1, 'p=inbox')); $is('normal list is the newest 30, with the older search ready', [count($ids($h)), $has($h, 'id="ibx-older"')], [30, true]);
$zero(['convs' => 450, 'unread' => ['conv5', 'conv333']]); $is('mine is found further back and reading stops there', [$ids($run($req(1, 'p=inbox&scan=1&sm=1'))), $lists()], [['conv140'], ['list 100', 'list 100']]);
$run($req(1, 'p=inbox&scan=1&sm=1')); $is('opening again reads nothing again', count($lists()), 2);
$is('the other member has none of his own', [$ids($run($req(2, 'p=inbox&scan=1&sm=1'))), count($lists())], [[], 2]);
$is('unread', $ids($run($req(1, 'p=inbox&scan=1&su=1'))), ['conv5', 'conv333']); $is('closed', $ids($run($req(1, 'p=inbox&scan=1&ss=closed'))), ['conv35']); $is('open leaves the closed one out', in_array('conv35', $ids($run($req(1, 'p=inbox&scan=1&ss=open'))), true), false);
$zero(['convs' => 0]);
// ترتيب الخدمة الافتراضي من أول المحادثة: الصفحة والردود الآلية تقرأ أحدث مئة، و«رسائل أقدم» تصل إلى الأولى
$z->freshen(); $zero(['long' => 250]); $ms = $z->messages('conv70', 'acc_fb1'); $is('newest hundred, oldest first', [count($ms['messages']), $ms['messages'][0]['message'], end($ms['messages'])['message'], $ms['pagination']['nextCursor'], msg_last_dir($ms)], [100, 'long 151', 'long 250', 'c100', 'outgoing']);
$h = $run($req(1, $uc('conv70'))); $is('page shows the end of a long talk', [$has($h, 'long 250'), $has($h, 'long 151'), $has($h, 'long 150<'), $has($h, 'data-older-go="c100"')], [true, true, false, true]);
$o1 = $J((string)curl_exec($req(1, $uc('conv70') . '&older=c100'))); $o2 = $J((string)curl_exec($req(1, $uc('conv70') . '&older=c200'))); $is('older pages reach the first message', [$has($o1['html'] ?? '', 'long 51<'), $o1['next'] ?? null, $has($o2['html'] ?? '', 'long 1<'), $o2['next'] ?? null], [true, 'c200', true, '']); $zero(['long' => 0]);
// inbox-21: محادثات لا رسائل، و24 المرسل لقارئ الشاشة
$z->freshen(); $zero(['unread' => ['conv1', 'conv2', 'conv3']]); $h = $run($req(1, 'p=inbox')); $is('three talks unread, not six messages', $has($h, '>3 غير مقروءة<'), true);
// inbox-16 و17: الردود المحفوظة
$sr = function (int $w, array $a) use ($run, $post, $J) { return $J($run($post($w, 'p=inbox', $a + ['action' => 'reply_save', 'shortcut' => 'zzr', 'body' => 'first'], true))); };
$r = $both([$post(1, 'p=inbox', ['action' => 'reply_save', 'shortcut' => 'zzr', 'body' => 'first'], true), $post(2, 'p=inbox', ['action' => 'reply_save', 'shortcut' => 'zzr', 'body' => 'second'], true)]); $r = array_map($J, $r);
$is('one shortcut, one reply', [(int)$db->query("SELECT COUNT(*) FROM saved_replies WHERE workspace_id = $wid AND shortcut = 'zzr'")->fetchColumn(), count(array_filter($r, function ($x) { return !empty($x['dup']); }))], [1, 1]);
$u2 = (int)$db->query("SELECT MAX(user_id) FROM workspace_users WHERE workspace_id = $wid")->fetchColumn(); $u1 = (int)$db->query("SELECT MIN(user_id) FROM workspace_users WHERE workspace_id = $wid")->fetchColumn(); $body = function () use ($db, $wid) { return $db->query("SELECT body FROM saved_replies WHERE workspace_id = $wid AND shortcut = 'zzr'")->fetchColumn(); };
$db->exec("UPDATE workspace_users SET role = '" . ed_role((int)$wid) . "' WHERE workspace_id = $wid AND user_id = $u2"); $db->exec("UPDATE saved_replies SET user_id = $u1, body = 'by one' WHERE workspace_id = $wid"); $r = $sr(2, ['replace' => 1, 'body' => 'taken']); $is('another person\'s reply stays', [$body(), !empty($r['error'])], ['by one', true]);
$db->exec("UPDATE saved_replies SET user_id = $u2 WHERE workspace_id = $wid"); $r = $sr(2, ['body' => 'mine']); $is('own reply asks first', [$r['can'] ?? null, $body()], [true, 'by one']); $sr(2, ['replace' => 1, 'body' => 'mine']); $is('own reply is replaced', $body(), 'mine');
// inbox-22: عضو بحسابين من ثلاثة يرى صفحة كاملة
save_setting('acc_perm_' . $wid, json_encode([$u2 => ['acc_fb1', 'acc_x2']])); $z->freshen(); $zero(['convs' => 120, 'accs' => ['acc_fb1', 'acc_x9', 'acc_x8', 'acc_x7', 'acc_x2']]); $h = $run($req(2, 'p=inbox')); preg_match_all('/data-key="(conv\d+)\|(\w+)"/', $h, $m); $is('a full page of own accounts', [count($m[1]) >= 30, array_values(array_unique($m[2])) == ['acc_x2', 'acc_fb1'] || array_values(array_unique($m[2])) == ['acc_fb1', 'acc_x2'], count(array_unique($m[1])) === count($m[1])], [true, true, true]);
save_setting('acc_perm_' . $wid, '{}'); $db->exec("UPDATE workspace_users SET role = 'owner' WHERE workspace_id = $wid AND user_id = $u2"); $zero(['convs' => 0, 'accs' => []]);
// inbox-18 و19 و32 و43
$db->exec("DELETE FROM msg_campaigns WHERE workspace_id = $wid"); $ctlc = function (int $id, string $op) use ($run, $post, $J) { return $J($run($post(1, 'p=inbox', ['action' => 'camp_ctl', 'id' => $id, 'op' => $op], true))); };
$zero(['fail' => array_fill(0, 5, '422')]); $id = $mk('gg', 6); $db->exec("UPDATE msg_campaigns SET user_id = $u1 WHERE id = $id"); camp_tick($wid, 20); $c = camp_public(camp_list($wid)[0]); $is('the reason is kept and shown', [$c['status'], $c['why'] !== ''], ['paused', true]); $is('and its owner is told', (int)$db->query("SELECT COUNT(*) FROM crm_notifs WHERE workspace_id = $wid AND user_id = $u1 AND kind = 'handoff' AND body LIKE 'توقفت حملة الرسائل%'")->fetchColumn(), 1);
$r = $ctlc($id, 'items'); $is('who missed it', [count($r['items'] ?? []), $r['items'][0]['name'] ?? '', $r['items'][0]['again'] ?? null, ($r['items'][0]['why'] ?? '') !== ''], [5, 'P 1', 1, true]);
$db->exec("UPDATE msg_campaign_items SET error = 'Zernio error (504)' WHERE campaign_id = $id AND conv_id = 'conv1'"); $r = $ctlc($id, 'again'); $is('only the refused are sent again', [$r['n'] ?? $r, (int)camp_get($wid, $id)['failed'], camp_get($wid, $id)['pause_why']], [4, 1, null]); camp_tick($wid, 20); $is('and they arrive once', [$st($id), $sent('conv1', 'gg'), $sent('conv2', 'gg')], [['failed', 'sent', 'sent', 'sent', 'sent', 'sent'], 0, 1]);
$id = $mk('hh', 2); $cb = ['message' => 'overlap', 'items' => ['conv1|acc_fb1', 'conv5|acc_fb1']] + $ca; $r = $J($run($post(1, 'p=inbox', ['dry' => 1] + $cb, true))); $is('already waiting elsewhere is left out', [$r['total'] ?? $r, $r['busy'] ?? null], [1, 1]); $r = $J($run($post(1, 'p=inbox', ['dry' => 1, 'overlap' => 1] + $cb, true))); $is('unless asked for', [$r['total'] ?? $r, $r['busy'] ?? null], [2, 0]);
$r = $J($run($post(1, 'p=inbox', ['only24' => 1, 'overlap' => 1] + $cb, true))); $is('the 24-hour choice is in its row', [(int)(camp_get($wid, (int)($r['id'] ?? 0))['only24'] ?? 0), (int)$db->query("SELECT COUNT(*) FROM settings WHERE name LIKE 'camp\\_only24%' OR name LIKE 'camp\\_resumed%'")->fetchColumn()], [1, 0]);
$db->exec("DELETE FROM msg_campaigns WHERE workspace_id = $wid"); $zero();
// comments-09 و14: أكثر من 100 تعليق، وتوقيت الشركة
$zero(['many' => 250]); $cq = 'p=comments&post=fbpost1&a=acc_fb1'; $cnt = function (string $h) { return preg_match_all('/class="cm-item[ "]/', $h); };
$h1 = $run($req(1, $cq)); $h3 = $run($req(1, $cq . '&n=3')); $is('comments page by page', [$cnt($h1), $cnt($h3), $has($h1, '&n=2'), $has($h3, 'data-cm-more')], [100, 250, true, false]); $is('company time is sent to the draw', $has($h1, '"tz":'), true);
$_GET['n'] = '3'; $ctl(['cm' => ['cm205' => [['id' => 'rx', 'message' => 'ok', 'createdTime' => gmdate('c'), 'from' => ['isOwner' => true]]]]]); $is('checks read the same pages', [array_keys(mo_owner_replies($z = new Zernio('k1'), 'fbpost1', 'acc_fb1')), mo_cm_pages()], [['cm205'], 3]); unset($_GET['n']);
// automations-04 و05 و08 و11 و06
$d = ['x' => 'h']; for ($i = 0; $i < 5000; $i++) $d["cm:$i"] = time() - 86400; $d['cm:old'] = time() - 5 * 86400; $t = acr_done_trim($d); $is('the replied log goes by age', [count($t), isset($t['cm:0']), isset($t['cm:old']), isset($t['x'])], [5001, true, false, true]);
$zero(['convs' => 120]); $is('every moved conversation is read', count(acr_convs($z, time() - 3600)), 120); $zero(['convs' => 120]); $is('and stops at the last run', count(acr_convs($z, time() + 60)), 50);
$zero(['convs' => 0]); save_setting('acr_' . $wid, '[]'); $aq = ['name' => 'R1', 'targets' => ['dm'], 'account_ids' => ['acc_fb1'], 'keywords' => 'سعر', 'match_mode' => 'contains', 'dm_mode' => 'fixed', 'dm_message' => 'x', 'is_active' => 1, 'send_mode' => 'send'];
$h = $run($post(1, 'p=automations&new=1', ['action' => 'create', 'cap' => 5000] + $aq)); $is('daily limit over 1000 is refused', [$has($h, 'الحد الأقصى للردود في اليوم 1000'), $rules()], [true, 0]);
$t0 = microtime(true); $zero(['gslow' => 1]); $r = $J($run($post(1, 'p=automations', ['action' => 'try_real'] + $aq, true))); $is('try on real messages', [$r['ok'] ?? $r, count($r['items'] ?? [])], [true, 8]); $is('all at once', count($gets('#/messages$#') ? [1] : []) . (microtime(true) - $t0 < 12 ? ' fast' : ' slow ' . round(microtime(true) - $t0)), '1 fast'); $zero();
$r = $J($run($post(1, 'p=automations', ['action' => 'posts', 'account_ids' => ['acc_fb1']], true))); $is('posts to choose from', [$r['items'][0]['id'] ?? $r, $r['items'][0]['tx'] ?? ''], ['777_1', 'Spring offer']);
// automations-02 وworkflows-03 و05 و06 و07: لا ردان على رسالة واحدة بلا سؤال
$run($post(1, 'p=automations&new=1', ['action' => 'create'] + $aq)); $rid = (string)(json_decode((string)$db->query("SELECT value FROM settings WHERE name = 'acr_$wid'")->fetchColumn(), true)[0]['id'] ?? ''); $wq = ['name' => 'Flow A', 'account_id' => 'acc_fb1', 'keywords' => 'كم السعر, طلب', 'match_type' => 'contains', 'text' => 'hello'];
$r = $J($run($post(1, 'p=workflows', ['action' => 'overlap'] + $wq, true))); $is('asked before a second reply', $has((string)($r['ask'] ?? ''), 'R1'), true);
$r = $J($run($post(1, 'p=workflows', ['action' => 'overlap', 'keywords' => 'شحن'] + $wq, true))); $is('other words: no question', $r['ask'] ?? null, '');
$run($post(1, 'p=workflows', ['action' => 'create'] + $wq)); $wf1 = (string)array_key_last($ctl()['wf']); $r = $J($run($post(1, 'p=workflows', ['action' => 'toggle_json', 'id' => $wf1, 'on' => '1'], true))); $is('turning it on asks too', [isset($r['ask']), $ctl()['wf'][$wf1]['status']], [true, 'draft']);
$r = $J($run($post(1, 'p=workflows', ['action' => 'toggle_json', 'id' => $wf1, 'on' => '1', 'force' => '1'], true))); $is('and works when confirmed', [$r['ok'] ?? null, $ctl()['wf'][$wf1]['status']], [true, 'active']);
$run($post(1, 'p=automations', ['action' => 'toggle_json', 'id' => $rid, 'on' => ''], true)); $r = $J($run($post(1, 'p=automations', ['action' => 'toggle_json', 'id' => $rid, 'on' => '1'], true))); $is('the rule asks about the flow', $has((string)($r['ask'] ?? json_encode($r)), 'Flow A') ?: $r, true);
$h = $run($post(1, 'p=workflows', ['action' => 'create', 'name' => 'Flow B', 'run' => 1, 'stop_from' => $wf1, 'stop_old' => 1] + $wq)); $w = $ctl()['wf']; $is('a copy stops the original', [$w[$wf1]['status'], end($w)['status'], $has($h, 'وأُوقف الأصل')], ['paused', 'active', true]);
$k = count($w); $h = $run($post(1, 'p=workflows&new=1', ['action' => 'create', 'name' => str_repeat('n', 150)] + $wq)); $is('long name is refused', [$has($h, 'الاسم أطول من 100 حرف'), count($ctl()['wf'])], [true, $k]);
$many = []; for ($i = 1; $i <= 120; $i++) $many["wm$i"] = ['_id' => "wm$i", 'name' => "W $i", 'accountId' => 'acc_fb1', 'status' => 'paused']; $zero(['wf' => $many]); $is('all flows are listed', count(wa_fresh(function () use ($z) { return ip_workflows($z); })), 120); save_setting('acr_' . $wid, '[]'); $zero();
// التفاعل مع التعليقات
$zero(['likes' => []]); $lk = function (array $x, int $u = 1, string $acc = 'acc_fb1') use ($run, $post, $J) { return $J($run($post($u, 'p=comments&post=fbpost1&a=' . $acc, $x + ['action' => 'c_like', 'ids' => ['cm1'], 'on' => '1', 'r' => 'LIKE'], true))); };
$r = $lk([]); $is('like', [$r['ok'] ?? null, $r['on'] ?? null, $ctl()['likes'] ?? null], [true, true, ['cm1' => 'LIKE']]);
$r = $lk(['on' => '0']); $is('unlike', [$r['on'] ?? null, $ctl()['likes'] ?? null], [false, []]);
$r = $lk([], 1, 'acc_wa1'); $is('platform without likes', [isset($r['error']), $ctl()['likes']], [true, []]); $r = $lk(['r' => 'HACK']); $is('unknown reaction', [isset($r['error']), $ctl()['likes']], [true, []]);
$ctl(['lkerr' => 1]); $r = $lk([]); $is('reason is clear', $has((string)($r['error'] ?? ''), 'عن طريق فيسبوك'), true); $ctl(['lkerr' => 0]);
$z = new Zernio('k1'); $lc = 'urn:li:comment:(urn:li:activity:71,72)'; cml_set($z, 'lp1', $lc, 'acc_li', 'linkedin', true, 'PRAISE'); $is('linkedin reaction', $ctl()['likes'], [$lc => 'PRAISE']);
cml_set($z, 'lp1', $lc, 'acc_li', 'linkedin', true, 'EMPATHY'); $is('linkedin reaction is replaced', $ctl()['likes'], [$lc => 'EMPATHY']);
$db->exec("DELETE FROM mi_cache WHERE k LIKE 'cmlk%'"); cml_set($z, 'lp1', $lc, 'acc_li', 'linkedin', true, 'INTEREST'); $is('also one we did not record', $ctl()['likes'], [$lc => 'INTEREST']);
$sv = cml_saved('lp1', 'acc_li'); $is('remembered where the platform is silent', [cml_state(['id' => $lc, 'isLiked' => false], 'linkedin', $sv)[1], cml_state(['id' => 'x', 'isLiked' => true], 'facebook', $sv)[0], cml_can(['canLike' => true], 'youtube')], ['INTEREST', true, false]);
// رابط لحساب من شركة أخرى
$zero(); $h = $run($req(1, 'p=comments&post=far1&a=acc_far')); $is('unknown account', [$has($h, 'الحساب غير مربوط بهذه الشركة'), $has($h, 'name="to"'), $has($h, 'id="replyForm"')], [true, false, false]);
$uid1 = (int)$db->query("SELECT user_id FROM workspace_users WHERE workspace_id = $wid ORDER BY user_id LIMIT 1")->fetchColumn(); $db->exec("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('FarCo', 1, 'approved', 'active', NOW())"); $w2 = (int)$db->lastInsertId(); $db->exec("CREATE TABLE IF NOT EXISTS acc_health (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, acc_id VARCHAR(64) NOT NULL, st TINYINT NOT NULL, at DATETIME NOT NULL)"); $db->exec("INSERT INTO acc_health (workspace_id, acc_id, st, at) VALUES ($w2, 'acc_far', 1, NOW())");
$is('a company of others is not named', $has($run($req(1, 'p=comments&post=far1&a=acc_far')), 'FarCo'), false);
$db->exec("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES ($w2, $uid1, 'owner', 'active')"); $h = $run($req(1, 'p=comments&post=far1&a=acc_far')); $is('own company is offered', [$has($h, 'هذا المنشور من شركة FarCo'), $has($h, 'الانتقال إلى FarCo')], [true, true]);
$is('where to return', [away_to(['to' => 'comments', 'post' => 'urn:li:1', 'a' => 'x1']), away_to(['to' => 'admin', 'post' => '1', 'a' => 'x1']), away_to(['to' => 'inbox', 'c' => 'c1', 'a' => '//evil']), away_to(['to' => ['x'], 'a' => 'x'])], [url('comments', ['post' => 'urn:li:1', 'a' => 'x1']), '', '', '']);
$h = $run($post(1, 'p=switch', ['id' => $w2, 'to' => 'comments', 'post' => 'far1', 'a' => 'acc_far'])); $is('switched', $has($h, 'FarCo'), true); $run($post(1, 'p=switch', ['id' => $wid])); $db->exec("DELETE FROM workspace_users WHERE workspace_id = $w2; "); 
// الإرسال المؤكد يفرغ المفتاح: لا يُستعمل مفتاح رسالة في طلب آخر
$is('key is not left behind', Zernio::$idem, '');
echo $bad ? "msgs_safe: $bad of $n failed\n" : "msgs_safe: OK ($n)\n"; exit($bad ? 1 : 0);
