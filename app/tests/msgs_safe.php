<?php
// لا رسالة ولا رد ولا حملة تصل مرتين حين ينقطع الاتصال أو يضغط اثنان معًا. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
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
$zero = function (array $a = []) use ($ctl) { $ctl($a + ['msgs' => [], 'cm' => [], 'wf' => [], 'en' => [], 'fail' => [], 'hide' => 0, 'slow' => 0, 'log' => []]); };
$post = function (int $w, string $q, array $a, bool $aj = false) use ($req, &$tok) { return $req($w, $q, $a + ['_csrf' => $tok[$w]], $aj); };
$J = function (string $s) { return json_decode($s, true) ?: ['raw' => mb_substr($s, 0, 300)]; };
// inbox-13 وcomments-06: الاسم الأول
foreach (['عبد الرحمن العتيبي' => 'عبد الرحمن', 'عبدالله سالم' => 'عبدالله', 'أبو محمد' => 'أبو محمد', 'أم عبد الله' => 'أم عبد الله', 'د. سارة أحمد' => 'سارة', 'د.سارة' => 'سارة', 'م. أبو بكر' => 'أبو بكر', 'المهندس خالد' => 'خالد', 'Dr. Abdul Aziz' => 'Abdul Aziz', 'Drew Hall' => 'Drew', 'آل ثاني' => 'آل ثاني', 'أمل حسن' => 'أمل', 'د.' => '', '' => '', 'محمد' => 'محمد'] as $a => $b) $is("first name of $a", first_name((string)$a), $b);
$is('name in text', [name_fill("مرحبًا {name}، عرض\nجديد", ''), name_fill('أهلًا {الاسم}!', 'عبد الله علي'), name_fill('a  b , c', 'x')], ["مرحبًا، عرض\nجديد", 'أهلًا عبد الله!', 'a  b , c']);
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
$r = $J($run($post(2, 'p=inbox', $ca, true))); $is('same text is asked about', [!empty($r['ask']), (int)($r['twin'] ?? 0) > 0], [true, true]); $r = $J($run($post(2, 'p=inbox', $ca + ['again' => $r['twin'] ?? 0], true))); $is('made on purpose', [$cn(), $r['ok'] ?? null], [2, true]);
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
// broadcasts-02 و03
$bc = function (string $id) { return ['_id' => $id, 'name' => 'B', 'status' => 'draft', 'accountId' => 'acc_wa1', 'profileId' => 'prof1', 'platform' => 'whatsapp', 'recipientCount' => 3, 'createdAt' => gmdate('c'), 'template' => ['name' => 'tpl', 'language' => 'ar']]; };
$go = ['action' => 'send', 'confirm' => 1, 'expected' => 3];
$zero(['bc' => ['bcast001' => $bc('bcast001')]]); wa_send_claim('bcast001'); $h = $run($post(1, 'p=broadcasts', ['action' => 'delete', 'id' => 'bcast001'])); $is('not deleted while sending', [isset($ctl()['bc']['bcast001']), $has($h, 'فلا يمكن حذفها')], [true, true]); wa_send_release('bcast001');
$ctl(['fail' => ['none504']]); $h = $run($post(1, 'p=broadcasts', $go + ['id' => 'bcast001'])); $is('broadcast maybe', $has($h, 'وربما بدأ فعلًا'), true); wa_send_release('bcast001'); // كأن 15 دقيقة مرّت
$h = $run($post(2, 'p=broadcasts', $go + ['id' => 'bcast001'])); $is('needs a clear yes', [count($log('bc send')), $has($h, 'أكّد أنك راجعت ذلك'), $has($h, 'name="sure"')], [1, true, true]);
$s = $ctl(); $s['bc']['bcast001']['out'] = 'sent'; $ctl(['bc' => $s['bc']]); $run($post(2, 'p=broadcasts', $go + ['id' => 'bcast001', 'sure' => 1])); $is('messages left, never again', count($log('bc send')), 1);
$s['bc']['bcast001']['out'] = 'pending'; $ctl(['bc' => $s['bc']]); $run($post(2, 'p=broadcasts', $go + ['id' => 'bcast001', 'sure' => 1])); $is('after a clear yes', [count($log('bc send')), $ctl()['bc']['bcast001']['status']], [2, 'sending']);
// الإرسال المؤكد يفرغ المفتاح: لا يُستعمل مفتاح رسالة في طلب آخر
$is('key is not left behind', Zernio::$idem, '');
echo $bad ? "msgs_safe: $bad of $n failed\n" : "msgs_safe: OK ($n)\n"; exit($bad ? 1 : 0);
