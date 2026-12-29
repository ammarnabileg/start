<?php
/* شركة المرسل في البريد، ورقم ملخص الصباح: رقم «حسابي» وحده */
$_SERVER['HTTP_HOST'] = '127.0.0.1'; ob_start(); chdir(dirname(__DIR__, 2)); require 'app/core.php'; foreach (['zernio', 'ai', 'connectors', 'mailer'] as $q) if (is_file("app/$q.php")) require_once "app/$q.php"; foreach (glob('app/modules/*.php') as $m) require_once $m; ob_end_clean();
$n = 0; $bad = 0; $is = function (string $k, $got, $want) use (&$n, &$bad) { $n++; if ($got !== $want) { $bad++; echo "FAIL $k: ", json_encode($got, JSON_UNESCAPED_UNICODE), ' wanted ', json_encode($want, JSON_UNESCAPED_UNICODE), "\n"; } };
$db = db(); $w = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w ORDER BY id LIMIT 1")->fetch(); $wid = (int)$w['id']; $GLOBALS['__ws_override'] = $w; $_SESSION['uid'] = $_SESSION['user_id'] = 1; vendors_db13();
$x = 'zq' . bin2hex(random_bytes(4)); $me = 'me@own-company.com';
foreach (['a@sales.acme.com' => 'acme.com', 'a@mail.acme.com.sa' => 'acme.com.sa', 'a@gmail.com' => '', 'a@outlook.sa' => '', 'bad' => ''] as $e => $d) $is("domain of $e", mo_base($e), $d);
$is('a colleague gets no buttons', mo_card('x@own-company.com', $me, ''), null);
foreach (['a@mail.acme.com' => ['mail.acme.com', 'acme.com'], 'a@gmail.com' => [], 'a@mail.com' => []] as $e => $d) $is("company domains of $e", ms_doms($e), $d);
$db->prepare("INSERT INTO vendors (workspace_id, name, domain, services, status, rating, is_dist, is_vendor) VALUES (?, 'ZQ vendor', ?, '[]', 'potential', 0, 0, 1)")->execute([$wid, $x . 'p.com']); $vid = (int)$db->lastInsertId();
try {
    $pp = [['n' => 'Ali', 'e' => "ali@{$x}p.com"], ['n' => 'News', 'e' => "hello@mail.{$x}p.com"], ['n' => 'Other', 'e' => 'z@elsewhere-co.com']]; $fl = function () use (&$pp, $x, $me) { return array_column(mo_people(['p' => $pp, 'n' => 3], "hello@mail.{$x}p.com", $me)['p'], 'vc'); };
    $is('vendor people can be added', $fl(), [0, 0, -1]); $r = mo_people_add("ali@{$x}p.com", $me, json_encode([['name' => 'Ali', 'email' => "ali@{$x}p.com", 'phone' => '+966501234567'], ['name' => 'Other', 'email' => 'z@elsewhere-co.com'], ['email' => ['bad']]])); $is('only this company is added', [$r['n'], $r['ok_l']], [1, ["ali@{$x}p.com"]]);
    $is('the saved one is marked', $fl(), [1, 0, -1]); $r = mo_people_add("ali@{$x}p.com", $me, json_encode([['name' => 'Changed', 'email' => "ALI@{$x}p.com", 'phone' => '+966509999999']])); $q = $db->prepare('SELECT name, phone FROM vendor_contacts WHERE vendor_id = ?'); $q->execute([$vid]); $is('adding again changes nothing', [$r['n'], $q->fetchAll(PDO::FETCH_NUM)], [0, [['Ali', '+966501234567']]]);
    $e = ''; try { mo_people_add('a@not-a-vendor-co.com', $me, '[{"email":"a@not-a-vendor-co.com"}]'); } catch (RuntimeException $q) { $e = 'no'; } $is('not a vendor: refused', $e, 'no'); $is('not a vendor: no buttons', isset(mo_people(['p' => $pp], 'a@not-a-vendor-co.com', $me)['v']), false);
} finally { $db->prepare('DELETE FROM vendor_contacts WHERE vendor_id = ?')->execute([$vid]); $db->prepare('DELETE FROM vendors WHERE id = ?')->execute([$vid]); }
try {
    foreach (['t' => 'crm_companies', 'v' => 'vendors', 'c' => 'competitors'] as $k => $tb) {
        $em = "ali@mx.$x$k.com"; $c = mo_card($em, $me, 'Ali'); $is("$k: all three offered", $c['k'] ?? null, ['t', 'v', 'c']); $is("$k: domain", $c['d'] ?? null, "$x$k.com");
        $r = mo_add($em, $me, $k); $is("$k: link", isset($r['u'], $r['m']), true); $is("$k: hidden after adding", mo_card($em, $me, 'Ali'), null);
        $q = $db->prepare("SELECT COUNT(*) FROM $tb WHERE workspace_id = ? AND " . ($k === 'c' ? 'url' : 'domain') . ' LIKE ?'); $q->execute([$wid, "%$x$k.com%"]); $is("$k: one row", (int)$q->fetchColumn(), 1);
        $e = ''; try { mo_add($em, $me, 'v'); } catch (RuntimeException $q) { $e = 'no'; } $is("$k: second add refused", $e, 'no');
    }
    $db->prepare('UPDATE crm_companies SET hidden = 1 WHERE workspace_id = ? AND domain = ?')->execute([$wid, $x . 't.com']); $is('a removed target is offered again', isset(mo_card("ali@{$x}t.com", $me, '')['k']), true);
    $e = ''; try { mo_add("ali@{$x}n.com", $me, 'zz'); } catch (RuntimeException $q) { $e = 'no'; } $is('an unknown list is refused', $e, 'no');
} finally { foreach (['crm_companies' => 'domain', 'vendors' => 'domain', 'competitors' => 'url'] as $tb => $f) $db->prepare("DELETE FROM $tb WHERE workspace_id = ? AND $f LIKE ?")->execute([$wid, "%$x%"]); }
$u = 990077; $ph = '20100000' . random_int(1000, 9999); $co = '96650000' . random_int(1000, 9999); wa_agent_tables();
try {
    $db->prepare("INSERT INTO wa_agent_links (phone, workspace_id, user_id, scopes, active) VALUES (?, ?, ?, 'read', 1)")->execute([$co, $wid, $u]); $is('an integration number is never used', mv_phones($u), []);
    save_setting("uc_wa_num_{$u}", '201000000000'); save_setting("uc_wa_num_{$u}_2", $ph); save_setting("uc_wa_main_$u", "{$u}_2"); unset($GLOBALS['__settings']); $is('the main personal number is used', array_key_first(mv_phones($u)), '+' . $ph); $is('both are offered', count(mv_phones($u)), 2);
    mv_put($wid, $u, ['on' => 1, 'box' => 'x', 'hour' => 8, 'sent' => time()]); $is('done from an integration number is not taken', mv_ack($co, 'تم'), false); $is('by default only the main one', array_keys(mv_nums(mv_get($wid, $u), $u)), ['+' . $ph]); mv_put($wid, $u, ['on' => 1, 'box' => 'x', 'hour' => 8, 'nums' => ['+' . $ph => ['off' => time()], '+201000000000' => ['sent' => 5, 'miss' => 1], '+15550000000' => ['sent' => 1]]]); $is('a number no longer mine is dropped', array_keys(mv_nums(mv_get($wid, $u), $u)), ['+' . $ph, '+201000000000']); $is('an unlinked number is not answered', mv_ack($ph, 'تم'), false); $is('other words are not taken', mv_ack($ph, 'مرحبا'), false);
} finally { $db->prepare('DELETE FROM wa_agent_links WHERE user_id = ?')->execute([$u]); $db->prepare("DELETE FROM settings WHERE name IN (?, ?, ?, ?)")->execute(["uc_wa_num_$u", "uc_wa_num_{$u}_2", "uc_wa_main_$u", mv_key($wid, $u)]); }
echo $bad ? "mail_org_safe: $bad failed\n" : "mail_org_safe OK ($n checks)\n"; exit($bad ? 1 : 0);
