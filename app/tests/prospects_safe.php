<?php
// العملاء المستهدفون: عمليات جماعية مع تراجع، استيراد بأسباب الرفض، تصدير، فلاتر مشتركة، بريد لا يتكرر، سجل بصفحات. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من المتصفح
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $db = db();
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$web = function (string $jar, string $q, ?array $post = null) use ($base) { $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 30]; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]; curl_setopt_array($c, $o); $b = (string)curl_exec($c); $GLOBALS['code'] = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c); return $b; };
$tok = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Pr', 1, 'approved', 'active', NOW())")->execute(); $wid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, 'ZZ', ?)")->execute([$wid, json_encode(['crm.view', '_v4'])]); $role = 'r' . $db->lastInsertId();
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
$a = $lead(['tags' => 'vip, old']); $b = $lead(['stage' => 'contacted', 'owner_id' => $mem, 'tags' => 'old']); $c = $lead([]);
// جماعي
$r = $bulk([$a, $b, $c], 'stage', ['stage' => 'qualified']); $is('67 stage returns the previous values', [$r['done'], $r['prev']], [3, ['new' => [$a, $c], 'contacted' => [$b]]]);
$r = $bulk([$a, $b, $c], 'owner', ['owner' => $own]); $is('46 owner set in one go', [$r['done'], (int)$row($a)['owner_id'], (int)$db->query("SELECT COUNT(*) FROM crm_acts WHERE lead_id IN ($a,$b,$c) AND kind = 'note'")->fetchColumn()], [3, $own, 3]); $is('67 owner previous', $r['prev'][(string)$mem] ?? null, [$b]);
$r = $bulk([$a, $b, $c], 'untag', ['tag' => 'OLD']); $is('66 untag', [$r['done'], $r['skip'], $row($a)['tags'], $row($b)['tags']], [2, 1, 'vip', null]);
$r = $bulk([$a], 'tag', ['tag' => 'VIP']); $is('same tag in other case is not added', [$r['done'], $row($a)['tags']], [0, 'vip']); $bulk([$a, $c], 'tag', ['tag' => 'حار']); $is('tag added', [$row($a)['tags'], $row($c)['tags']], ['vip, حار', 'حار']);
$db->exec("UPDATE crm_leads SET tags = 'a,b,c,d,e,f,g,h,i,j,k,l' WHERE id = $c"); $r = $bulk([$c], 'tag', ['tag' => 'm']); $is('12 tags is the limit', [$r['ok'], $code], [false, 400]);
$r = $bulk([$a, $b], 'delete', [], true); $is('66 only a manager deletes', [$r['ok'], (bool)$row($a)], [false, true]);
$r = $bulk([$a, $b], 'delete'); $is('66 deleted to the trash', [$r['done'], count($r['trash']), $row($a)], [2, 2, false]); $r = $api(['action' => 'restore', 'trash' => $r['trash']], false, 'crm_leads'); $is('66 undo brings them back', [$r['done'], $row($a)['tags'], (int)$row($b)['owner_id']], [2, 'vip, حار', $own]);
$is('66 unknown pipeline', $bulk([$a], 'pipe', ['pl' => 'zz'])['ok'], false);
// استيراد
$db->prepare('UPDATE crm_leads SET phones = ? WHERE id = ?')->execute([json_encode(['+966501112233']), $a]); $mate = $lead(['owner_id' => $own, 'email' => 'mate@test.invalid']);
$rows = [['name' => 'N1', 'phone' => '0501234987', 'country' => 'SA'], ['name' => 'N2', 'phone' => '12'], ['name' => 'N3', 'phone' => '+966501112233']]; $n0 = (int)$db->query("SELECT COUNT(*) FROM crm_leads WHERE workspace_id = $wid")->fetchColumn();
$r = $api(['action' => 'import', 'rows' => json_encode($rows)], false, 'crm_leads'); $is('51, 52 import: extra numbers merge, bad rows are named', [$r['new'], $r['merged'], $r['skip'], $r['bad']], [1, 1, 1, [[1, 'contact']]]);
$r = $api(['action' => 'import', 'rows' => json_encode([['name' => 'M', 'email' => 'mate@test.invalid']])], true, 'crm_leads'); $is("52 a teammate's customer", [$r['locked'], $r['bad']], [1, [[0, 'mate']]]);
// تصدير
$h = $web($jo, 'p=prospects', ['_csrf' => $to, 'action' => 'export', 'sel' => "$a,$b"]); $is('53 selected rows by post: 16 columns', [count(str_getcsv(explode("\n", $h)[0])), substr_count(trim($h), "\n")], [16, 2]);
$web($jm, 'p=prospects', ['_csrf' => $tm, 'action' => 'export', 'sel' => (string)$c]); $x = $code; $web($jm, 'p=prospects&ajax=export'); $y = $code; $web($jm, 'p=crm_leads&export=csv'); $is('54 no export without the permission', [$x, $y, $code], [403, 403, 403]);
$is('54 roles saved before keep it', [array_slice(perms_norm(['crm.view', '_v2']), 0, 2), in_array('crm.export', perms_norm(['posts.view', '_v2']), true)], [['crm.view', 'crm.export'], false]);
// فلاتر
$v = $api(['action' => 'view_save', 'name' => 'V1', 'state' => json_encode(['q' => 'x'])])['views'][0]['id'] ?? ''; $r = $api(['action' => 'view_update', 'id' => $v, 'name' => 'V2', 'team' => 1]); $is('39 renamed and shared', [$r['views'][0]['name'] ?? null, $r['views'][0]['sh'] ?? 0, $r['views'][0]['s'] ?? null], ['V2', 1, ['q' => 'x']]);
$h = $web($jm, 'p=prospects'); $is('39 the team sees it', strpos($h, '"name":"V2"') !== false, true); $r = $api(['action' => 'view_update', 'id' => $v, 'name' => 'V3'], true); $is('39 a member cannot change it', [$r['ok'], $code], [false, 403]); $api(['action' => 'view_del', 'id' => $v], true); $is('39 or delete it', count($GLOBALS['x9'] = $api(['action' => 'view_save', 'name' => 'mine', 'state' => '{"q":"1"}'])['views']), 2);
$r = $api(['action' => 'view_del', 'id' => $v]); $is('39 the manager deletes it', array_column($r['views'], 'name'), ['mine']);
// نص، سجل، تكرار
$r = $api(['action' => 'edit', 'id' => $a, 'name' => str_repeat('س', 240), 'title' => '', 'company' => 'Zed']); $is('70 a long name is kept', mb_strlen($row($a)['name']), 240); $q = with_lang('ar', function () use ($db, $a) { return implode('|', array_map('crm_act_tr', $db->query("SELECT body FROM crm_acts WHERE lead_id = $a AND body IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN))); }); $is('76 change is in the history', strpos($q, 'تغيّرت الشركة من «-» إلى «Zed»') !== false, true);
$is('59 duplicate check looks at extra numbers', strpos($api(['action' => 'dupc', 'phone' => '+966501112233'])['dup'] ?? '', 'سسس') !== false, true); $is('59 a teammate stays unnamed', strpos($api(['action' => 'dupc', 'email' => 'mate@test.invalid'], true)['dup'] ?? '', 'L4'), false);
for ($i = 0; $i < 40; $i++) $db->prepare("INSERT INTO crm_acts (workspace_id, lead_id, kind, body) VALUES (?, ?, ?, ?)")->execute([$wid, $c, $i % 4 ? 'note' : 'call', "a$i"]); $r = $get('ajax=acts&id=' . $c); $z = $get('ajax=acts&id=' . $c . '&before=' . end($r['acts'])['id']); $is('32 history in pages', [count($r['acts']), $r['acts'][0]['body'], $r['acts_n']['call'], count($z['acts']) >= 10, count(array_intersect(array_column($r['acts'], 'id'), array_column($z['acts'], 'id')))], [30, 'a39', 10, true, 0]);
$r = $get('ajax=acts&id=' . $c . '&kind=call'); $is('32 one kind', array_unique(array_column($r['acts'], 'kind')), ['call']);
$is('83 tags on demand', in_array('حار', $get('ajax=tags')['tags'] ?? [], true), true); $h = $web($jo, 'p=prospects'); $is('83 not in the page', strpos($h, 'allTags'), false);
// ترتيب وأرقام
$db->exec("UPDATE crm_leads SET deal_value = 900 WHERE id = $b"); $r = $get('ajax=rows&sort=value&dir=-1&page=0'); $is('sort by value', preg_match('/data-mk-row data-id="(\d+)"/', $r['html'], $m) ? (int)$m[1] : 0, $b); $r = $get('ajax=stats'); $is('live numbers', isset($r['stat']), true);
// مكالمة: تُسجل فورًا ثم تُلحق نتيجتها
$n1 = (int)$db->query("SELECT COUNT(*) FROM crm_acts WHERE lead_id = $b AND kind = 'call'")->fetchColumn(); $r = $api(['action' => 'log', 'id' => $b, 'kind' => 'call', 'pending' => 1], false, 'crm_leads'); $act = (int)($r['act'] ?? 0); $oc = array_keys(crm_call_outcomes())[0]; $api(['action' => 'log', 'id' => $b, 'kind' => 'call', 'outcome' => $oc, 'of' => $act], false, 'crm_leads');
$is('call and its outcome are one entry', [$act > 0, (int)$db->query("SELECT COUNT(*) FROM crm_acts WHERE lead_id = $b AND kind = 'call'")->fetchColumn() - $n1, (string)$db->query("SELECT body FROM crm_acts WHERE id = $act")->fetchColumn() !== ''], [true, 1, true]);
// درجة، ترجمة السجل، بريد لا يتكرر
ai_as_workspace($wid, function () use ($is, $wid, $db, $a) {
    $L = ['stage' => 'qualified', 'phone' => '1', 'email' => '', 'title' => '', 'source' => 'tender', 'last_contact_at' => date('Y-m-d H:i:s'), 'created_at' => date('Y-m-d H:i:s'), 'pipeline' => 'sales']; $s0 = crm_score(['source' => 'x'] + $L)[0]; $is('73 tender source counts', crm_score($L)[0] - $s0, 8);
    $e = with_lang('en', function () { return [crm_act_tr('🤝 اتسلّم لـ Sami: شكرا'), crm_act_tr(t('حُذفت الصفقة: %s', 'X')), crm_act_tr('كلام كتبه شخص')]; }); $is('69 system lines follow the reader', [preg_match('/[\x{0621}-\x{064A}]/u', explode('Sami', $e[0])[0]), $e[2]], [0, 'كلام كتبه شخص']);
    $k = 'bmtest' . $wid; $l = crm_lead($a); $l['email'] = 'a@test.invalid'; $t = substr(hash_hmac('sha256', $k, app_key()), 0, 32); $db->prepare('INSERT INTO crm_mails (workspace_id, lead_id, token, subject) VALUES (?, ?, ?, ?)')->execute([$wid, $a, $t, 's']);
    save_setting('smtp_' . $wid, ''); try { $r = smtp_config($wid) ? crm_send_email($l, 's', 'b', '', $k) : ['sent' => 0, 'had' => 1]; } catch (Throwable $x) { $r = [$x->getMessage()]; } $is('56 the same send is not repeated', [$r['sent'] ?? null, $r['had'] ?? null], [0, 1]);
});
// إلغاء الاشتراك: صفحات العميل، ولا يُنفَّذ بفتح الرابط
$tk = bin2hex(random_bytes(16)); $db->prepare('INSERT INTO crm_mails (workspace_id, lead_id, token, subject) VALUES (?, ?, ?, ?)')->execute([$wid, $a, $tk, 's']); $db->exec("UPDATE crm_leads SET unsub = 0 WHERE id = $a"); $wl0 = (string)setting('ws_lang_' . $wid, ''); $un = fn() => (int)$db->query("SELECT unsub FROM crm_leads WHERE id = $a")->fetchColumn();
$pg = function (string $q, bool $post = false, string $al = '') { $c = curl_init(getenv('TEST_BASE2') . '/index.php?p=crm_t&' . $q); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['Accept-Language: ' . $al]] + ($post ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => ''] : [])); $h = (string)curl_exec($c); return [curl_getinfo($c, CURLINFO_RESPONSE_CODE), preg_match('/<html lang="(\w+)" dir="(\w+)"/', $h, $m) ? $m[1] . $m[2] : '', preg_match('~<title>[^<]+</title>~', $h) && substr_count($h, '<h1>') === 1, strpos($h, '<form method="post"') !== false]; };
foreach (['ar' => 'arrtl', 'en' => 'enltr'] as $l => $w) { save_setting('ws_lang_' . $wid, $l); $is("unsubscribe asks first ($l)", [$pg("k=$tk&x=1"), $pg("k=$tk&x=1&y=1"), $un()], [[200, $w, true, true], [200, $w, true, true], 0]); }
$is('unsubscribe after the button', [$pg("k=$tk&x=1&y=1", true), $un()], [[200, 'enltr', true, false], 1]); $is('unknown link', [$pg('k=' . str_repeat('0', 32) . '&x=1', false, 'ar-SA,ar;q=0.9'), $pg('x=1', true, 'ar')], [[404, 'arrtl', true, false], [404, 'arrtl', true, false]]);
// شركة مغلقة: 410 وصفحة واضحة، ولا كتابة
$db->exec("UPDATE crm_leads SET unsub = 0 WHERE id = $a"); $all = fn() => [$un(), $db->query("SELECT COUNT(*), COALESCE(MAX(id), 0) FROM crm_acts WHERE lead_id = $a")->fetch(PDO::FETCH_NUM), $db->query("SELECT opens, clicks, opened_at, clicked_at FROM crm_mails WHERE token = '$tk'")->fetch(PDO::FETCH_NUM), $db->query("SELECT next_at, next_note, updated_at FROM crm_leads WHERE id = $a")->fetch(PDO::FETCH_NUM)]; $b0 = $all();
$ws0 = (string)$db->query("SELECT status FROM workspaces WHERE id = $wid")->fetchColumn(); $db->exec("UPDATE workspaces SET status = 'deleted' WHERE id = $wid"); $lk = 'https://example.com/x'; $sg = crm_url_sig($wid, $lk);
$is('closed company', [$pg("k=$tk&x=1"), $pg("k=$tk&x=1&y=1", true), $pg("k=$tk&o=1")[0], $pg("k=$tk&s=$sg&u=" . urlencode($lk))[0]], [[410, 'enltr', true, false], [410, 'enltr', true, false], 410, 404]); $is('closed company: nothing written', $all(), $b0);
$db->prepare('UPDATE workspaces SET status = ? WHERE id = ?')->execute([$ws0, $wid]); $is('open again', $pg("k=$tk&x=1")[0], 200);
save_setting('ws_lang_' . $wid, $wl0); $db->exec("UPDATE crm_leads SET unsub = 0 WHERE id = $a");
echo $bad ? "$bad of $n failed\n" : "OK $n checks\n"; exit($bad ? 1 : 0);
