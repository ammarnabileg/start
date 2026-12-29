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
// 21 و22: عضو يشاهد فقط
$do(['action' => 'contact', 'vendor_id' => $x, 'name' => 'Person', 'email' => 'p@known-co.com']); $pid = (int)$db->query("SELECT id FROM vendor_contacts WHERE vendor_id = $x")->fetchColumn();
$m2 = 'v2' . $mail; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Two', ?, ?, 'user')")->execute([$m2, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $u2 = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'editor', 'active')")->execute([$wid, $u2]);
@unlink($jar); $web('p=pref&lang=ar'); $web('p=login', ['_csrf' => $csrf($web('p=login')), 'email' => $m2, 'password' => 'Safe-pass-1']); $h = $web('p=vendors'); $t = $csrf($h);
$is('member sees the page without export', [strpos($h, 'data-mk-row') !== false, strpos($h, 'id="vd-csv"')], [true, false]); $is('member cannot export', $do(['action' => 'csv'])['ok'] ?? null, false);
$is('member cannot delete a person', [$do(['action' => 'contact_del', 'vendor_id' => $x, 'id' => $pid])['ok'] ?? null, (int)$db->query("SELECT COUNT(*) FROM vendor_contacts WHERE id = $pid")->fetchColumn()], [false, 1]);
$is('member cannot delete a quote', [$do(['action' => 'rfq_q_del', 'qid' => $qid])['ok'] ?? null, (int)$db->query("SELECT COUNT(*) FROM vendor_rfq_quotes WHERE id = $qid")->fetchColumn()], [false, 1]);
@unlink($jar); echo ($bad ? "$bad failed of $n\n" : "OK vendors: $n checks\n"); exit($bad ? 1 : 0);
