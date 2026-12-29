<?php
// الموردون: الأسعار والترسية والدومين المكرر وصلاحيات الحذف والتصدير. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $jar = tempnam(sys_get_temp_dir(), 'jar');
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$web = function (string $q, ?array $post = null, bool $follow = true) use ($base, $jar) {
    $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 40];
    if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)];
    curl_setopt_array($c, $o); return html_entity_decode((string)curl_exec($c), ENT_QUOTES);
};
$csrf = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$db = db(); $mail = 'vend' . getmypid() . '@test.invalid';
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Safe', ?, ?, 'user')")->execute([$mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Safe', ?, 'approved', 'active', NOW())")->execute([$uid]); $wid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $uid]);
$w = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch(); $GLOBALS['__ws_override'] = $w;
$web('p=pref&lang=ar'); // النصوص المفحوصة بالعربية
$web('p=login', ['_csrf' => $csrf($web('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']);
$t = $csrf($web('p=vendors')); $is('page opens', $t !== '', true);
$do = function (array $a) use ($web, &$t) { $r = $web('p=vendors', $a + ['_csrf' => $t]); $i = strpos($r, '{'); return $i === false ? [] : (json_decode(substr($r, $i), true) ?: []); };
foreach (['1.234,50' => '1234.5', '1,234.50' => '1234.5', '١٬٢٣٤٫٥٠' => '1234.5', '1,234' => '1234', '12,50' => '12.5', '1 234,50' => '1234.5', '0.250' => '0.25', '' => '', '-50' => null, '1.234' => null, 'abc' => null, '31.12.2025' => null] as $k => $v) $is("price $k", vendors_price((string)$k), $v);
$g = vendors_q_guess("Quotation\nGrand total: SAR 1.234,50"); $is('quote file in European format', $g['total'], '1234.5');
$row = function (int $id) use ($db) { return $db->query("SELECT * FROM vendors WHERE id = $id")->fetch(); };
$tab = function (string $k, int $id) use ($web) { return strpos($web('p=vendors&k=' . $k), 'data-mk-row data-id="' . $id . '"') !== false; };
// 03: تبقى الشركة في تبويبها حتى يظهر دليل
$v = (int)($do(['action' => 'save', 'name' => 'Only Name', 'kind' => 'vendor'])['id'] ?? 0); $d = (int)($do(['action' => 'save', 'name' => 'Lone Dist', 'kind' => 'dist'])['id'] ?? 0);
$is('new vendor stays in its tab', [$tab('v', $v), $tab('dist', $v)], [true, false]); $is('new distributor stays in its tab', [$tab('v', $d), $tab('dist', $d)], [false, true]);
$do(['action' => 'link', 'vendor_id' => $v, 'dist_id' => $d]); $do(['action' => 'unlink', 'vendor_id' => $v, 'dist_id' => $d]); $is('unlinked distributor stays', $tab('dist', $d), true);
// 07 و08: الدومين المكرر
$x = (int)($do(['action' => 'save', 'name' => 'Known Co', 'domain' => 'known-co.com', 'kind' => 'vendor', 'phone' => '0501234567', 'country' => 'السعودية', 'notes' => 'old note'])['id'] ?? 0);
$r = $do(['action' => 'dist', 'parent_id' => $v, 'id' => $d, 'name' => 'Lone Dist', 'domain' => 'known-co.com']); $is('taken domain refused', [$r['ok'] ?? null, $row($d)['domain']], [false, null]);
$r = $do(['action' => 'dist', 'parent_id' => $v, 'name' => '', 'domain' => 'known-co.com', 'notes' => 'new note', 'email' => 'a@known-co.com']); $is('existing company is named', [$r['existed'] ?? null, $r['id'] ?? null, $r['differs'] ?? null, $row($x)['notes']], ['Known Co', $x, true, 'old note']);
$do(['action' => 'dist', 'parent_id' => $v, 'id' => $x, 'merge' => 1, 'name' => '', 'domain' => 'known-co.com', 'notes' => 'new note', 'email' => 'a@known-co.com']); $y = $row($x); $is('update keeps old data', [$y['name'], $y['notes'], $y['email'], $y['phone'], $y['domain']], ['Known Co', "old note\nnew note", 'a@known-co.com', '0501234567', 'known-co.com']);
// 27: واتساب برقم محلي
$is('local number gets its country code', $do(['action' => 'get', 'id' => $x])['v']['wa'] ?? null, '966501234567'); $is('list link', strpos($web('p=vendors'), 'https://wa.me/966501234567') !== false, true);
// 11 إلى 14: الأسعار والترسية
$db->prepare("INSERT INTO vendor_rfqs (workspace_id, user_id, title, items, results, status, sent_n, total_n) VALUES (?, ?, 'R', '[{\"item\":\"Cable\",\"qty\":\"2\"}]', ?, 'waiting', 2, 2)")->execute([$wid, $uid, json_encode([['id' => $v, 'name' => 'Only Name', 'ok' => true], ['id' => $x, 'name' => 'Known Co', 'ok' => true]])]); $q = (int)$db->lastInsertId();
$co = function (int $c, array $a) use ($do, $q) { $r = $do(['action' => 'rfq_co', 'id' => $q, 'cid' => $c] + $a); $z = []; foreach ($r['results'] ?? [] as $s) if ($s['id'] === $c) $z = $s; return [$r['ok'] ?? null, $z['price'] ?? null, $z['reply'] ?? null, !empty($z['award']), $r['status'] ?? null]; };
$is('negative price refused', $co($v, ['price' => '-50'])[0], false); $is('unclear price refused', $co($v, ['price' => '1.234'])[0], false); $is('nothing was saved', $db->query("SELECT status FROM vendor_rfqs WHERE id = $q")->fetchColumn(), 'waiting');
$is('european price', $co($v, ['price' => '1.234,50']), [true, '1234.5', 'replied', false, 'quoted']);
$r = $do(['action' => 'rfq_upd', 'id' => $q, 'status' => 'won']); $is('no award without a winner', [$r['ok'] ?? null, $r['need'] ?? null], [false, 'winner']);
$is('award', $co($v, ['award' => 1])[4], 'won'); $is('declined winner loses the award', $co($v, ['reply' => 'declined']), [true, '1234.5', 'declined', false, 'waiting']);
$co($x, ['award' => 1]); $r = $do(['action' => 'rfq_upd', 'id' => $q, 'status' => 'lost']); $is('lost clears the winner', [$r['status'] ?? null, count(array_filter(array_column($r['results'] ?? [], 'award')))], ['lost', 0]);
$is('bad status', $do(['action' => 'rfq_upd', 'id' => $q, 'status' => 'zzz'])['ok'] ?? null, false); $is('missing request', $do(['action' => 'rfq_upd', 'id' => 99999999, 'status' => 'lost'])['ok'] ?? null, false);
$is('bad item price', $do(['action' => 'rfq_q_save', 'id' => $q, 'cid' => $v, 'items' => '[{"i":0,"p":"-5","n":""}]'])['ok'] ?? null, false);
$r = $do(['action' => 'rfq_q_save', 'id' => $q, 'cid' => $x, 'cur' => 'SAR', 'items' => '[{"i":0,"p":"1.000,25","n":""}]']); $qid = (int)($r['quotes'][0]['id'] ?? 0); $is('item prices', [$r['quotes'][0]['items'][0]['p'] ?? null, $r['quotes'][0]['total'] ?? null], ['1000.25', '2000.5']);
$is('dinar with three decimals', [$co($v, ['price' => '125.750', 'cur' => 'KWD'])[1], $co($v, ['price' => '1.234'])[1], vendors_price('125.755', 'KWD'), vendors_price('1,234.500', 'BHD')], ['125.75', '1.234', '125.755', '1234.5']);
// 02 و23: التصدير
$r = $do(['action' => 'csv', 'ids' => (string)$x]); $is('export columns', $r['rows'][0] ?? null, ['Known Co', 'known-co.com', 'a@known-co.com', '0501234567', '', 'السعودية', '', 0, t('محتمل'), '']);
// 25: زميل عدّل الشركة بعد فتحها
$g = $do(['action' => 'get', 'id' => $x])['v']; $base0 = ['action' => 'save', 'id' => $x, 'name' => $g['name'], 'domain' => $g['domain'], 'email' => $g['email'], 'country' => $g['country'], 'status' => $g['status'], 'rating' => $g['rating'], 'notes' => $g['notes'], 'services' => '[]'];
$is('save with the version it opened', $do($base0 + ['phone' => '0501111111', 'rev' => $g['rev']])['ok'] ?? null, true); $r = $do($base0 + ['phone' => '0502222222', 'rev' => $g['rev']]);
$is('older window is stopped with the differences', [$r['ok'] ?? null, $r['clash'] ?? null, $r['now']['phone'] ?? null, $row($x)['phone']], [false, [[t('الهاتف'), '0501111111', '0502222222', 'phone']], '0501111111', '0501111111']);
$is('confirmed save goes through', [$do($base0 + ['phone' => '0502222222', 'rev' => $r['rev'] ?? ''])['ok'] ?? null, $row($x)['phone']], [true, '0502222222']); $is('same content does not ask', $do($base0 + ['phone' => '0502222222', 'rev' => 'old'])['ok'] ?? null, true);
$do(['action' => 'link', 'vendor_id' => $v, 'dist_id' => $x]); $r = $do(['action' => 'dist', 'parent_id' => $v, 'id' => $x, 'rev' => 'old', 'name' => 'Known Co', 'domain' => 'known-co.com', 'phone' => '0509999999']); $is('distributor form too', [$r['ok'] ?? null, $row($x)['phone']], [false, '0502222222']);
// 42 إلى 60: التحقق والتكرار والروابط والعمليات الجماعية
$A = (int)$do(['action' => 'save', 'name' => 'Alpha Co', 'kind' => 'vendor', 'country' => 'KSA'])['id']; $B2 = (int)$do(['action' => 'save', 'name' => 'Beta Co', 'kind' => 'vendor', 'country' => 'السعودية'])['id']; $C3 = (int)$do(['action' => 'save', 'name' => 'Gamma Co', 'kind' => 'vendor', 'country' => 'Egypt'])['id'];
$ct = function (array $a) use ($do, $A) { return $do(['action' => 'contact', 'vendor_id' => $A] + $a); }; $np = function () use ($db, $A) { return (int)$db->query("SELECT COUNT(*) FROM vendor_contacts WHERE vendor_id = $A")->fetchColumn(); };
$ct(['name' => 'Sam', 'email' => 'Sam@alpha.test']); $is('same person twice is one', [$ct(['name' => 'Sam', 'email' => 'sam@alpha.test'])['ok'] ?? null, $np()], [true, 1]);
$r = $ct(['name' => 'Samuel', 'email' => 'sam@alpha.test']); $is('same email is refused with the person', [$r['ok'] ?? null, ($r['dup'] ?? 0) > 0, $np()], [false, true, 1]);
$ct(['phone' => '0501112223']); $is('same phone written otherwise', [$ct(['phone' => '+966 50 111 2223'])['ok'] ?? null, $np()], [false, 2]);
$is('nameless is stored empty', $db->query("SELECT name FROM vendor_contacts WHERE vendor_id = $A AND phone = '0501112223'")->fetchColumn(), '');
$is('phone must be a phone', [$ct(['phone' => 'call me'])['field'] ?? null, $ct(['phone' => '123'])['field'] ?? null, $do(['action' => 'save', 'id' => $C3, 'name' => 'Gamma Co', 'phone' => 'abc'])['field'] ?? null, $do(['action' => 'dist', 'parent_id' => $A, 'name' => 'Zed', 'phone' => '12'])['field'] ?? null], ['phone', 'phone', 'phone', 'phone']);
$is('arabic digits and extension', [vendors_phone_in('٠٥٠١٢٣٤٥٦٧'), vendors_phone_in('+966 11 234 5678 ext 12'), vendors_phone_in('')], ['0501234567', '+966 11 234 5678 ext 12', '']);
$is('linkedin links', [vendors_linkedin_in('linkedin.com/in/some-one/?x=1'), vendors_linkedin_in('https://sa.linkedin.com/company/acme'), vendors_linkedin_in('https://linkedin.com/'), vendors_linkedin_in('https://linkedin.com.evil.test/in/a'), $ct(['email' => 'q@q.test', 'linkedin' => 'https://linkedin.com/feed'])['field'] ?? null], ['https://www.linkedin.com/in/some-one', 'https://www.linkedin.com/company/acme', null, null, 'linkedin']);
$is('deleting a person twice', $do(['action' => 'contact_del', 'vendor_id' => $A, 'id' => 99999999])['gone'] ?? null, 1);
$r = $do(['action' => 'save', 'name' => 'Alpha Co', 'kind' => 'vendor']); $tw = (int)($r['id'] ?? 0); $is('same name warns and saves', [$r['ok'] ?? null, $r['twin']['id'] ?? null], [true, $A]); $is('no warning while the name stays', isset($do(['action' => 'save', 'id' => $tw, 'name' => 'Alpha Co'])['twin']), false);
$do(['action' => 'link', 'vendor_id' => $A, 'dist_id' => $B2]); $r = $do(['action' => 'link', 'vendor_id' => $B2, 'dist_id' => $A]); $is('reverse link asks', [$r['ok'] ?? null, $r['reverse'] ?? null, (int)$db->query("SELECT COUNT(*) FROM vendor_links WHERE vendor_id = $B2")->fetchColumn()], [false, 1, 0]);
$is('reverse link after the answer', [$do(['action' => 'link', 'vendor_id' => $B2, 'dist_id' => $A, 'force' => 1])['ok'] ?? null, (int)$db->query("SELECT COUNT(*) FROM vendor_links WHERE vendor_id = $B2")->fetchColumn()], [true, 1]);
$rowsOf = function (array $q) use ($web) { return json_decode(strstr($web('p=vendors&ajax=rows&' . http_build_query($q)), '{') ?: '', true)['total'] ?? null; }; $is('one country however it is written', [$rowsOf(['co' => 'sa', 'q' => 'a co']), $rowsOf(['co' => 'السعودية', 'q' => 'a co']), $rowsOf(['co' => 'eg', 'q' => 'gamma'])], [2, 2, 1]);
$is('distributor city', [$do(['action' => 'dist', 'parent_id' => $A, 'name' => 'City Dist', 'city' => 'Jeddah'])['ok'] ?? null, $db->query("SELECT city FROM vendors WHERE workspace_id = $wid AND name = 'City Dist'")->fetchColumn()], [true, 'Jeddah']);
$r = $do(['action' => 'bulk', 'op' => 'status', 'v' => 'paused', 'ids' => "$A,$C3,99999999"]); $is('bulk status', [$r['n'] ?? null, $row($A)['status'], $row($C3)['status']], [2, 'paused', 'paused']); $is('bulk bad value', $do(['action' => 'bulk', 'op' => 'status', 'v' => 'zz', 'ids' => (string)$A])['ok'] ?? null, false);
$do(['action' => 'bulk', 'op' => 'svc', 'v' => 'Cabling', 'ids' => "$A,$C3"]); $r = $do(['action' => 'bulk', 'op' => 'svc', 'v' => 'cabling', 'ids' => "$A,$C3"]); $is('bulk service once', [$r['n'] ?? null, $r['skip'] ?? null, vendors_svc_names($row($C3)['services'])], [0, 2, ['Cabling']]);
$r = $do(['action' => 'bulk', 'op' => 'link', 'v' => $A, 'ids' => "$A,$B2,$C3"]); $is('bulk link', [$r['n'] ?? null, $r['skip'] ?? null, (int)$row($C3)['is_dist']], [1, 2, 1]);
$is('raw errors stay in the log', [vendors_err(new PDOException('SQLSTATE[HY000] secret'), 'قل'), vendors_err(new AiException('x', 402), 'قل') !== 'قل'], ['قل', true]);
foreach ([$A, $B2, $C3, $tw] as $z) $do(['action' => 'del', 'id' => $z]); $do(['action' => 'del', 'id' => (int)$db->query("SELECT id FROM vendors WHERE workspace_id = $wid AND name = 'City Dist'")->fetchColumn()]); $db->exec("DELETE FROM vendor_trash WHERE workspace_id = $wid");
// 24: سلة المحذوفات
$do(['action' => 'contact', 'vendor_id' => $x, 'name' => 'Trash Person', 'email' => 't@known-co.com']); $was = $row($x); $r = $do(['action' => 'del', 'id' => $x]); $tid = (int)($r['trash'][0] ?? 0);
$n1 = function (string $s) use ($db) { return (int)$db->query("SELECT COUNT(*) FROM $s")->fetchColumn(); };
$is('deleted with its people and links', [$row($x), $n1("vendor_contacts WHERE vendor_id = $x"), $n1("vendor_links WHERE dist_id = $x")], [false, 0, 0]); $is('shown in the bin', $do(['action' => 'trash'])['items'][0]['name'] ?? null, 'Known Co');
$z = (int)$do(['action' => 'save', 'name' => 'Taker', 'domain' => 'known-co.com', 'kind' => 'vendor'])['id']; $is('taken domain blocks the restore', [$do(['action' => 'restore', 'ids' => $tid])['ok'] ?? null, $n1("vendor_trash WHERE id = $tid")], [false, 1]); $do(['action' => 'del', 'id' => $z]);
$is('restored as it was', [$do(['action' => 'restore', 'ids' => $tid])['ok'] ?? null, $row($x) == $was, $n1("vendor_contacts WHERE vendor_id = $x"), $n1("vendor_links WHERE dist_id = $x AND vendor_id = $v"), $n1("vendor_trash WHERE id = $tid")], [true, true, 1, 1, 0]);
$do(['action' => 'contact_del', 'vendor_id' => $x, 'id' => $n1('(SELECT 1) z') ? (int)$db->query("SELECT id FROM vendor_contacts WHERE vendor_id = $x")->fetchColumn() : 0]); $do(['action' => 'unlink', 'vendor_id' => $v, 'dist_id' => $x]);
$fd = UPLOADS_DIR . '/rfq/' . $wid; @mkdir($fd, 0775, true); $fp = $wid . '/' . str_repeat('a', 32) . '.pdf'; file_put_contents(UPLOADS_DIR . '/rfq/' . $fp, 'x'); $db->exec("UPDATE vendor_rfqs SET file_path = '$fp' WHERE id = $q"); $rq0 = $db->query("SELECT * FROM vendor_rfqs WHERE id = $q")->fetch(); $qn = $n1("vendor_rfq_quotes WHERE rfq_id = $q");
$r = $do(['action' => 'rfq_del', 'id' => $q]); $is('quote request goes to the bin, file kept', [$r['ok'] ?? null, $n1("vendor_rfqs WHERE id = $q"), $n1("vendor_rfq_quotes WHERE rfq_id = $q"), is_file(UPLOADS_DIR . '/rfq/' . $fp)], [true, 0, 0, true]);
$is('quote request restored', [$do(['action' => 'restore', 'ids' => (int)$r['trash'][0]])['ok'] ?? null, $db->query("SELECT * FROM vendor_rfqs WHERE id = $q")->fetch() == $rq0, $n1("vendor_rfq_quotes WHERE rfq_id = $q")], [true, true, $qn]);
$r = $do(['action' => 'rfq_del', 'id' => $q]); $tr = (int)$r['trash'][0]; $is('fresh items are not purged', [vendors_trash_purge($wid), is_file(UPLOADS_DIR . '/rfq/' . $fp)], [0, true]); $keep = $db->query("SELECT * FROM vendor_trash WHERE id = $tr")->fetch(PDO::FETCH_ASSOC);
$db->exec("UPDATE vendor_trash SET created_at = NOW() - INTERVAL 31 DAY WHERE id = $tr"); $is('nothing is erased while the switch is off', [vendors_trash_purge($wid), $do(['action' => 'restore', 'ids' => $tr])['ok'] ?? null], [0, true]);
$r = $do(['action' => 'rfq_del', 'id' => $q]); $tr = (int)$r['trash'][0]; save_setting('vendor_trash_auto', '1');
$db->exec("UPDATE vendor_trash SET created_at = NOW() - INTERVAL 31 DAY WHERE id = $tr"); $is('too old to restore', $do(['action' => 'restore', 'ids' => $tr])['ok'] ?? null, false); $db->exec("UPDATE vendor_trash SET created_at = NOW() WHERE id = $tr"); $do(['action' => 'restore', 'ids' => $tr]);
$tf = $wid . '/' . str_repeat('b', 32) . '.pdf'; file_put_contents(UPLOADS_DIR . '/rfq/' . $tf, 'x'); $db->prepare("INSERT INTO vendor_trash (workspace_id, kind, ref_id, name, data, created_at) VALUES (?, 'rfq', 1, 'old', ?, NOW() - INTERVAL 31 DAY)")->execute([$wid, json_encode(['row' => ['file_path' => $tf]])]);
$is('after 30 days the file goes too', [vendors_trash_purge($wid), is_file(UPLOADS_DIR . '/rfq/' . $tf), is_file(UPLOADS_DIR . '/rfq/' . $fp)], [1, false, true]); @unlink(UPLOADS_DIR . '/rfq/' . $fp); save_setting('vendor_trash_auto', '0');
// 19: القائمة الكبيرة من الخادم
$ins = $db->prepare("INSERT INTO vendors (workspace_id, name, domain, country, services, status, created_by, is_vendor) VALUES (?, ?, ?, ?, ?, ?, ?, 1)"); $db->beginTransaction(); for ($i = 0; $i < 1500; $i++) $ins->execute([$wid, sprintf('%s %04d', $i % 2 ? 'Bulk' : 'شركة أحمد', $i), "bulk$i.example", $i % 3 ? 'مصر' : 'السعودية', json_encode($i % 5 ? [] : ['Cables'], JSON_UNESCAPED_UNICODE), $i % 4 ? 'potential' : 'active', $uid]); $db->commit();
$list = function (array $a) use ($web) { $r = $web('p=vendors&' . http_build_query($a + ['ajax' => 'rows'])); return [json_decode(substr($r, (int)strpos($r, '{')), true) ?: [], strlen($r)]; }; $raw = function (string $u) use ($base, $jar) { $c = curl_init($base . '/index.php?' . $u); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar]); $r = (string)curl_exec($c); return [json_decode(substr($r, (int)strpos($r, '{')), true) ?: [], strlen($r)]; };
[$j, $sz] = $raw('p=vendors&ajax=rows&' . http_build_query(['q' => 'احمد'])); $is('server search ignores hamza', [$j['total'] ?? null, substr_count($j['html'] ?? '', 'data-mk-row')], [750, 50]); $is('first search under 150 KB (' . round($sz / 1024) . ')', $sz < 150 * 1024, true);
[$j] = $raw('p=vendors&ajax=rows&' . http_build_query(['q' => 'bulk', 'st' => 'active', 'co' => 'مصر', 'so' => 'name', 'd' => -1])); $want = $n1("vendors WHERE workspace_id = $wid AND (name LIKE '%bulk%' OR domain LIKE '%bulk%') AND status = 'active' AND country = 'مصر'"); $is('filters together', $j['total'] ?? null, $want);
[$j] = $raw('p=vendors&ajax=ids&' . http_build_query(['svc' => '["cables"]'])); $is('all results by service', count($j['ids'] ?? []), 300); [$j2] = $raw('p=vendors&ajax=rows&off=1450&n=50&q=bulk'); $is('last page', substr_count($j2['html'] ?? '', 'data-mk-row'), $j2['total'] - 1450 > 50 ? 50 : max(0, $j2['total'] - 1450));
// 20: سجل التسعير بعد 300 طلب
$ins = $db->prepare("INSERT INTO vendor_rfqs (workspace_id, user_id, title, deadline, items, results, status, sent_n, total_n) VALUES (?, ?, ?, ?, '[]', ?, ?, 1, 1)"); $db->beginTransaction(); for ($i = 0; $i < 420; $i++) $ins->execute([$wid, $uid, "Big $i", $i === 7 ? '2020-01-01' : '', json_encode([['id' => $v, 'name' => $i === 3 ? 'شركة نادرة' : 'Co', 'ok' => true, 'reply' => $i % 2 ? 'replied' : '']], JSON_UNESCAPED_UNICODE), $i % 2 ? 'quoted' : 'waiting']); $db->commit();
[$j] = $raw('p=vendors&ajax=rfqs'); $is('log counts everything', [$j['n'], count($j['items']), $j['sum']['cnt']['quoted'] ?? 0, $j['sum']['replied']], [421, 50, $n1("vendor_rfqs WHERE workspace_id = $wid AND status = 'quoted'"), 210 + count(array_filter(json_decode($rq0['results'], true), function ($c) { return ($c['reply'] ?? '') === 'replied'; }))]);
[$j] = $raw('p=vendors&ajax=rfqs&off=400'); $is('the oldest are reachable', [count($j['items']), $j['items'][20]['id'] ?? null], [21, $q]); [$j] = $raw('p=vendors&ajax=rfqs&' . http_build_query(['q' => 'نادرة'])); $is('search by company in an old request', array_column($j['items'], 'title'), ['Big 3']);
[$j] = $raw('p=vendors&ajax=rfqs&so=dl&st=quoted'); $is('nearest deadline first', $j['items'][0]['title'] ?? null, 'Big 7'); [$j] = $raw('p=vendors&ajax=rfqs&all=1'); $is('export has every request', count($j['items']), 421);
// رفض الحفظ بسبب تعديل زميل لا يغيّر المدينة
$do(['action' => 'dist', 'parent_id' => $x, 'name' => 'City Dist', 'city' => 'Riyadh']); $cd = (int)$db->query("SELECT id FROM vendors WHERE workspace_id = $wid AND name = 'City Dist'")->fetchColumn();
$is('a refused distributor edit leaves the city', [$do(['action' => 'dist', 'parent_id' => $x, 'id' => $cd, 'name' => 'City Dist 2', 'city' => 'Dammam', 'rev' => 'old'])['ok'] ?? null, $db->query("SELECT city FROM vendors WHERE id = $cd")->fetchColumn()], [false, 'Riyadh']);
// 21 و22: عضو يشاهد فقط
$do(['action' => 'contact', 'vendor_id' => $x, 'name' => 'Person', 'email' => 'p@known-co.com']); $pid = (int)$db->query("SELECT id FROM vendor_contacts WHERE vendor_id = $x")->fetchColumn();
$m2 = 'v2' . $mail; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Two', ?, ?, 'user')")->execute([$m2, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $u2 = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'editor', 'active')")->execute([$wid, $u2]);
@unlink($jar); $web('p=pref&lang=ar'); $web('p=login', ['_csrf' => $csrf($web('p=login')), 'email' => $m2, 'password' => 'Safe-pass-1']); $h = $web('p=vendors'); $t = $csrf($h);
$is('member sees the page without export', [strpos($h, 'data-mk-row') !== false, strpos($h, 'id="vd-csv"')], [true, false]); $is('member cannot export', $do(['action' => 'csv'])['ok'] ?? null, false);
$is('member cannot delete a person', [$do(['action' => 'contact_del', 'vendor_id' => $x, 'id' => $pid])['ok'] ?? null, (int)$db->query("SELECT COUNT(*) FROM vendor_contacts WHERE id = $pid")->fetchColumn()], [false, 1]);
$is('member cannot delete a quote', [$do(['action' => 'rfq_q_del', 'qid' => $qid])['ok'] ?? null, (int)$db->query("SELECT COUNT(*) FROM vendor_rfq_quotes WHERE id = $qid")->fetchColumn()], [false, 1]);
@unlink($jar); echo ($bad ? "$bad failed of $n\n" : "OK vendors: $n checks\n"); exit($bad ? 1 : 0);
