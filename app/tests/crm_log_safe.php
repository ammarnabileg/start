<?php
// سجل العميل وملاحظة المتابعة بلغة القارئ: كل نوع يُكتب بلغة ويُقرأ بالأخرى، وكلام الأشخاص يبقى حرفيًا. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من المتصفح
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
require_once __DIR__ . '/ed_role.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $db = db();
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$web = function (string $jar, string $q, ?array $post = null) use ($base) { $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30]; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]; curl_setopt_array($c, $o); $b = (string)curl_exec($c); $GLOBALS['code'] = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c); return $b; };
$tok = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Pr', 1, 'approved', 'active', NOW())")->execute(); $wid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, 'ZZ', ?)")->execute([$wid, json_encode(['crm.view', PERM_MARK])]); $role = 'r' . $db->lastInsertId();
$who = function (string $k, string $r) use ($db, $web, $tok, $wid): array { $mail = $k . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute([$k, $mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $id = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, ?, 'active')")->execute([$wid, $id, $r]); $jar = tempnam(sys_get_temp_dir(), 'jar'); $web($jar, 'p=pref&lang=ar'); $web($jar, 'p=login', ['_csrf' => $tok($web($jar, 'p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']);
    return [$id, $jar, preg_match('/"csrf":"([^"]+)"/', $web($jar, 'p=prospects'), $m) ? $m[1] : '']; };
[$own, $jo, $to] = $who('Pro', 'owner'); [$mem, $jm, $tm] = $who('Prm', $role); $is('both open the page', [$to !== '', $tm !== ''], [true, true]);
$js = function (string $h) { return json_decode(substr($h, (int)strpos($h, '{')), true) ?: []; };
$api = function (array $d, bool $m = false, string $p = 'prospects') use ($web, $js, $jo, $jm, $to, $tm) { return $js($web($m ? $jm : $jo, 'p=' . $p, $d + ['_csrf' => $m ? $tm : $to])); };
$get = function (string $q, bool $m = false) use ($web, $js, $jo, $jm) { return $js($web($m ? $jm : $jo, 'p=prospects&' . $q)); };
$lead = function (array $x) use ($db, $wid): int { static $i = 0; $i++; $x += ['workspace_id' => $wid, 'name' => 'L' . $i, 'source' => 'manual', 'stage' => 'new', 'phone' => '+9665' . str_pad((string)(70000000 + $i), 8, '0')]; $db->prepare('INSERT INTO crm_leads (' . implode(',', array_keys($x)) . ') VALUES (' . rtrim(str_repeat('?,', count($x)), ',') . ')')->execute(array_values($x)); return (int)$db->lastInsertId(); };
$row = function (int $id) use ($db) { return $db->query("SELECT * FROM crm_leads WHERE id = $id")->fetch(PDO::FETCH_ASSOC); };
$bulk = function (array $ids, string $op, array $x = [], bool $m = false) use ($api) { return $api(['action' => 'bulk', 'op' => $op, 'ids' => $ids] + $x, $m, 'crm_leads'); };
$lang = function (string $l) use ($web, $jo) { $web($jo, 'p=pref&lang=' . $l); };
$acts = function (int $id, string $l = 'en') use ($get, $lang): array { $lang($l); return array_column($get('ajax=acts&id=' . $id)['acts'] ?? [], 'body'); };
$raw = function (int $id) use ($db): string { return (string)$db->query("SELECT body FROM crm_acts WHERE lead_id = $id ORDER BY id DESC LIMIT 1")->fetchColumn(); };
$GLOBALS['__ws_override'] = $db->query("SELECT * FROM workspaces WHERE id = $wid")->fetch(PDO::FETCH_ASSOC);
$arab = function (string $s): bool { return (bool)preg_match('/[\x{0621}-\x{064A}]/u', $s); };
$json = function ($x): bool { return (bool)preg_match('/\{\\\\?"(t|l|ar)\\\\?":/', is_string($x) ? $x : json_encode($x, JSON_UNESCAPED_UNICODE)); };
$a = $lead(['name' => 'Acme']); $b = $lead(['name' => 'Beta']);
// كل نوع: يُكتب والواجهة عربية ويُقرأ بالإنجليزية، ثم العكس
foreach ([['ar', 'en', $a], ['en', 'ar', $b]] as [$w, $r, $id]) { $lang($w); $o = $w === 'ar' ? $own : $mem;
    $api(['action' => 'edit', 'id' => $id, 'name' => 'Zed ' . $w, 'title' => 'CEO', 'company' => 'NewCo'], false);
    $bulk([$id], 'owner', ['owner' => $mem]); $bulk([$id], 'stage', ['stage' => 'qualified']);
    $api(['action' => 'task_add', 'title' => 'Send quote', 'lead' => $id], false, 'crm_leads'); $tid = (int)$db->query("SELECT MAX(id) FROM crm_tasks WHERE lead_id = $id")->fetchColumn();
    $api(['action' => 'task_done', 'task' => $tid], false, 'crm_leads'); $api(['action' => 'task_del', 'task' => $tid], false, 'crm_leads');
    $api(['action' => 'deal_save', 'id' => $id, 'title' => 'Deal A', 'value' => '500', 'status' => 'open'], false, 'crm_leads');
    $api(['action' => 'log', 'id' => $id, 'kind' => 'call', 'outcome' => 'answered', 'body' => 'spoke to Sam'], false, 'crm_leads');
    $api(['action' => 'log', 'id' => $id, 'kind' => 'call', 'outcome' => 'busy'], false, 'crm_leads');
    $x = $acts($id, $r); $is("$w to $r: entries", count($x) >= 9, true); $is("$w to $r: no code shown", $json($x), false);
    if ($r === 'en') $is('nothing left in Arabic', array_values(array_filter($x, $arab)), []); else $is('every entry is in Arabic', array_values(array_filter($x, function ($s) use ($arab) { return !$arab($s); })), []); }
$x = $acts($a, 'en'); $is('outcome in English', [in_array('[Reply] spoke to Sam', $x, true), in_array('[Busy / hung up]', $x, true)], [true, true]); $is('stage in English', (bool)preg_grep('/ → /u', $x), true); $is('stage in Arabic', (bool)preg_grep('/ ← /u', $acts($a, 'ar')), true);
// ملاحظة المتابعة: تُترجم، وتبقى بمفتاحها إن حُفظت بلا تغيير
$lang('en'); $n0 = (string)$row($a)['next_note']; $shown = (string)($get('ajax=card&id=' . $a)['d']['next_note'] ?? ''); $is('retry note in English', [$shown, note_dec($n0) !== null], ['Call again (Busy / hung up)', true]) ;
$api(['action' => 'next', 'id' => $a, 'when' => 'note', 'note' => $shown]); $is('saved unchanged keeps the key', $row($a)['next_note'], $n0);
$api(['action' => 'save', 'id' => $a, 'next_note' => $shown, 'next_at' => date('Y-m-d\TH:i', time() + 90000)], false, 'crm_leads'); $is('kept from the full form too', $row($a)['next_note'], $n0);
$api(['action' => 'next', 'id' => $a, 'when' => 'note', 'note' => $shown . '!']); $is('changed text is saved as typed', $row($a)['next_note'], $shown . '!');
// كلام الأشخاص حرفيًا ولو طابق جملة للنظام أو صيغة الحفظ
$see = function (string $s): string { return str_replace("\u{200B}", '', $s); };
foreach (['نموذج الموقع', 'أُزيل المسؤول', 'Site form', '{"t":"أُزيل المسؤول"}', '{"t":"%5$s %d","a":["x"]}', '{"l":["a","b"]}', '100% مؤكد %s'] as $i => $s) { $c = $lead([]); $lang('ar'); $api(['action' => 'log', 'id' => $c, 'kind' => 'note', 'body' => $s], false, 'crm_leads'); $is("typed text $i", [$see($acts($c, 'en')[0] ?? ''), $see($acts($c, 'ar')[0] ?? '')], [$s, $s]);
    $db->exec("UPDATE crm_leads SET next_at = NOW() + INTERVAL 1 DAY WHERE id = $c"); $api(['action' => 'next', 'id' => $c, 'when' => 'note', 'note' => $s]); $lang('en'); $is("typed follow-up $i", $see((string)($get('ajax=card&id=' . $c)['d']['next_note'] ?? '')), $s); }
$is('a broken stored format does not break the page', note_text('{"t":"%5$s %d","a":["x"]}'), '%5$s %d');
// الضغطة الثانية، والقديم
$c = $lead([]); $lang('ar'); foreach ([1, 2] as $_) $r = $api(['action' => 'log', 'id' => $c, 'kind' => 'call', 'outcome' => 'answered', 'body' => 'hi'], false, 'crm_leads'); $is('a second click is one entry', [$r['again'] ?? false, count(preg_grep('/^\[/u', $acts($c)))], [true, 1]);
$db->prepare("INSERT INTO crm_acts (workspace_id, lead_id, kind, body) VALUES (?, ?, 'note', ?)")->execute([$wid, $c, 'نص قديم كتبه شخص']); $is('old text stays', $acts($c)[0], 'نص قديم كتبه شخص');
// أعداد المكالمات: القديم باللغتين والجديد
foreach (['ar', 'en'] as $l) $db->prepare("INSERT INTO crm_acts (workspace_id, lead_id, user_id, kind, body) VALUES (?, ?, ?, 'call', ?)")->execute([$wid, $c, $own, '[' . with_lang($l, 'crm_call_outcomes')['answered'] . '] old']);
$rep = array_values(array_filter(crm_team_report(date('Y-m-d H:i:s', time() - 86400), date('Y-m-d H:i:s', time() + 86400)), function ($x) use ($own) { return (int)$x['id'] === $own; }))[0] ?? []; $is('answered calls: old and new', [$rep['calls'] ?? 0, $rep['answered'] ?? 0], [7, 5]);
// الطول
$long = str_repeat('طويل ', 700); $api(['action' => 'log', 'id' => $c, 'kind' => 'call', 'outcome' => 'later', 'body' => $long], false, 'crm_leads'); $is('a long body fits and stays readable', [mb_strlen($raw($c)) <= 2000, note_dec($raw($c)) !== null, mb_strlen($acts($c)[0]) > 1500], [true, true, true]);
// البحث بلغة القارئ، ولا يطابق رموز الحفظ
$find = function (string $q, string $l) use ($web, $js, $jo, $lang) { $lang($l); return $js($web($jo, 'p=search&q=' . urlencode($q)))['leads'] ?? []; };
$is('found in English', in_array($a, array_column($find('Busy hung', 'en'), 'id'), true), true); $is('found in Arabic', in_array($a, array_column($find('مشغول', 'ar'), 'id'), true), true); $is('snippet has no code', $json($find('spoke to Sam', 'en')), false); $is('snippet found', count($find('spoke to Sam', 'en')), 2); $is('storage format is not searchable', $find('"en":', 'en'), []);
// الدمج والاستعادة
$lang('ar'); $d = $lead(['name' => 'Dup', 'company' => 'Other', 'stage' => 'qualified']); $e = $lead(['name' => 'Keep', 'company' => 'Main']); $GLOBALS['__ws_override'] = $db->query("SELECT * FROM workspaces WHERE id = $wid")->fetch(PDO::FETCH_ASSOC); $r = $api(['action' => 'merge', 'a' => $d, 'b' => $e, 'keep' => $e], false, 'crm_leads'); $x = $acts($e, 'en'); $is('merge note in English', [(bool)preg_grep('/Dup/', $x), array_values(array_filter($x, $arab))], [true, []]);
// تنبيه المتابعة: معطى مترجم للقارئ
notif_add($wid, $own, $a, 'followup', ['ميعاد متابعة %s: %s', 'Zed', $n0]); $nr = crm_notifs($own, 5)[0] ?? []; $row0 = $db->query("SELECT * FROM crm_notifs WHERE workspace_id = $wid ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC); $tx = with_lang('en', function () use ($row0) { return notif_text($row0); }); $is('follow-up alert in English', [$arab($tx), $json($tx)], [false, false]);
// إشعارات الجرس: كل نوع يُقرأ بلغة القارئ، والأسماء كما هي
$bell = function (int $u, string $l) use ($db, $wid): string { $r = $db->query("SELECT * FROM crm_notifs WHERE workspace_id = $wid AND user_id = $u ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC); return with_lang($l, function () use ($r) { return notif_text($r); }); };
$lang('ar'); $web($jo, 'p=team', ['_csrf' => $to, 'action' => 'role', 'user_id' => $mem, 'role' => ed_role((int)$wid)]); $x = [$bell($mem, 'en'), $bell($mem, 'ar')]; $is('role change', [$arab($x[0]), $json($x), $arab($x[1]), strpos($x[0], 'Pro') !== false], [false, false, true, true]);
rt_notify($wid, $mem, ['انتهى دورك المؤقت، وعدت إلى دورك: %s', ed_role((int)$wid)]); $x = [$bell($mem, 'en'), $bell($mem, 'ar')]; $is('temporary role ended', [$arab($x[0]), $json($x), $arab($x[1])], [false, false, true]);
wa_sched_note('zzb', ['uid' => $own, 'told' => []]); wa_sched_tell('zzb', 'left', function () { return ['أُلغيت الحملة المجدولة «%s» لأن فيها من ألغى الاشتراك، ولم تُجدول من جديد: %s', 'Promo', note('الموعد قريب جدًا.'), 'zzb']; }, false); $x = [$bell($own, 'en'), $bell($own, 'ar')]; $is('scheduled campaign', [$arab($x[0]), $json($x), strpos($x[0], 'Promo') !== false, strpos($x[1], 'قريب') !== false, strpos($x[0], 'zzb')], [false, false, true, true, false]);
notif_add($wid, $own, null, 'competitor', ['%s: %s%s', 'Rival', note_by(function () { return comp_ev_title('price_up', 'Basic'); }), note_list([' ', note('و%s تنبيه آخر', 3)], '')]); $x = [$bell($own, 'en'), $bell($own, 'ar')]; $is('competitor alert', [$arab($x[0]), $json($x), strpos($x[0], 'Rival: ') === 0, strpos($x[0], ' and 3 more') !== false, $arab($x[1])], [false, false, true, true, true]);
$no = '{"t":"أُزيل المسؤول"}'; notif_add($wid, $own, null, 'approval', ['رفض المدير منشورك: %s', note_raw($no)]); $is('a typed reason stays as typed', $see($bell($own, 'en')), 'The manager rejected your post: ' . $no); $lr = str_repeat('سبب ', 70); notif_add($wid, $own, null, 'approval', ['رفض المدير منشورك: %s', $lr]); $is('a long reason is not cut at 200', mb_strlen($bell($own, 'ar')) > 270, true);
$lang('en'); $fd = json_decode(substr($h = $web($jo, 'p=alerts&feed=1'), (int)strpos($h, '{')), true)['items'] ?? []; $leaf = []; array_walk_recursive($fd, function ($v) use (&$leaf) { $leaf[] = (string)$v; }); $is('the bell feed has the alerts and no code', [(bool)preg_grep('/Rival: /', $leaf), array_values(array_filter($leaf, function ($v) use ($json, $no) { return $json(str_replace($no, '', $v)); }))], [true, []]);
$db->prepare("INSERT INTO crm_notifs (workspace_id, user_id, kind, body) VALUES (?, ?, 'team', ?)")->execute([$wid, $own, 'إشعار قديم']); $is('an old alert stays', $bell($own, 'en'), 'إشعار قديم');
// سجل النشاط: التفاصيل بلغة القارئ، والأسماء كما كُتبت
$det = function (string $a, string $d, string $l): string { return with_lang($l, function () use ($a, $d) { return act_tr($a, $d); }); };
$ql = ['title' => 'A', 'limit' => '', 'close_at' => '', 'owner' => 0, 'on' => 1, 'q' => [1]]; $fd = act_line('بلا اسم', frm_changes($ql, ['title' => 'حُذف', 'on' => 0, 'q' => [1, 2]] + $ql, [])); $x = $det('form.update', $fd, 'en'); $is('form change: words translated, typed titles kept', [$json($x), strpos($x, 'بلا اسم: ') === 0, strpos($x, ' حُذف') !== false, $arab(str_replace(['بلا اسم', 'حُذف'], '', $x))], [false, true, true, false]);
$is('and in Arabic', [strpos($y = $det('form.update', $fd, 'ar'), 'العنوان') !== false, $json($y)], [true, false]); $is('a form called like a fixed phrase', $det('form.create', 'بلا اسم', 'en'), 'بلا اسم');
$fd = note_list(['3 ← ', note_raw('من غير فولدر')], ''); $is('a folder called like a fixed phrase', $det('media.move', $fd, 'en'), '3 ← من غير فولدر'); $x = $det('media.move', note_list(['3 ← ', note('من غير فولدر')], ''), 'en'); $is('no folder', [$arab($x), $json($x)], [false, false]);
$is('old details still translated', $arab($det('media.purge', 'تفريغ السلة: 7', 'en')), false); $x = $det('admin.user_create', note_list(['a@b.c', ' · ', note('مدير منصة'), ' · شركة'], ''), 'en'); $is('new admin', [strpos($x, 'a@b.c · ') === 0, strpos($x, 'مدير') === false, strpos($x, ' · شركة') !== false], [true, true, true]);
$lk = with_lang('en', function () { return crm_note_likes('admin', ACT_LOG_KEYS); }); $q = $db->prepare('SELECT ? LIKE ?'); $hit = 0; foreach ($lk as $k) { $q->execute([note('مدير منصة'), $k]); $hit += (int)$q->fetchColumn(); } $is('search in the reader\'s language finds the saved detail', $hit, 1);
// النموذج العام وتغيّر البيانات
$dn = pub_diff_note(['merged' => 1, 'name' => 'Old', 'phone' => '+966500000001', 'email' => 'a@test.invalid'], 'New', '+966500000002', 'b@test.invalid'); $is('visitor differences', with_lang('en', function () use ($dn, $arab) { $z = note_text($dn); return [$arab($z), substr_count($z, "\n")]; }), [false, 3]);
$is('every log key is translated', array_values(array_filter(CRM_LOG_KEYS, function ($k) use ($arab) { return with_lang('en', function () use ($k, $arab) { return $arab(t($k)); }); })), []);
echo $bad ? "$bad of $n failed\n" : "OK $n checks\n"; exit($bad ? 1 : 0);
