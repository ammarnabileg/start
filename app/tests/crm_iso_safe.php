<?php
// عزل عمل كل بائع: طرق غير صفحة العملاء، وحالات الطلب المتزامنة والمتأخرة. بيانات وهمية فقط
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $db = db();
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$mk = function (string $jar, string $q, ?array $post = null) use ($base) { $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40]; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]; curl_setopt_array($c, $o); return $c; };
$web = function (string $jar, string $q, ?array $post = null) use ($mk) { $c = $mk($jar, $q, $post); curl_setopt($c, CURLOPT_COOKIEJAR, $jar); $b = (string)curl_exec($c); $GLOBALS['code'] = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c); return $b; };
$js = function (string $h) { return json_decode(substr($h, (int)strpos($h, '{')), true) ?: []; };
$tok = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$db->exec("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Iso', 1, 'approved', 'active', NOW())"); $wid = (int)$db->lastInsertId();
$who = function (string $k, array $p) use ($db, $web, $tok, $wid): array { $r = 'owner'; if ($p) { $db->prepare('INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, ?, ?)')->execute([$wid, $k, json_encode(array_merge($p, ['_v5']))]); $r = 'r' . $db->lastInsertId(); }
    $mail = $k . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute([$k, $mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $id = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, ?, 'active')")->execute([$wid, $id, $r]); $jar = tempnam(sys_get_temp_dir(), 'jar'); $web($jar, 'p=pref&lang=ar'); $web($jar, 'p=login', ['_csrf' => $tok($web($jar, 'p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']);
    return [$id, $jar, preg_match('/"csrf":"([^"]+)"/', $web($jar, 'p=prospects'), $m) ? $m[1] : '']; };
$sell = ['crm.view', 'crm.quotes', 'crm.reports', 'crm.capture', 'crm.brief', 'crm.export', 'crm.targets'];
$O = $who('Iso_boss', []); $A = $who('Iso_ann', $sell); $B = $who('Iso_bob', $sell); $V = $who('Iso_eye', array_merge($sell, ['crm.all'])); $M = $who('Iso_mov', ['crm.view', 'crm.assign']);
$is('everyone signed in', in_array('', [$O[2], $A[2], $B[2], $V[2], $M[2]], true), false);
$do = function (array $u, array $d, string $p = 'crm_leads') use ($web, $js) { return $js($web($u[1], 'p=' . $p, $d + ['_csrf' => $u[2]])); };
$lead = function (string $nm, ?int $o, array $x = []) use ($db, $wid): int { static $i = 0; $i++; $x += ['workspace_id' => $wid, 'name' => $nm, 'owner_id' => $o, 'source' => 'manual', 'stage' => 'new', 'phone' => '+9665' . (71000000 + $i)]; $db->prepare('INSERT INTO crm_leads (' . implode(',', array_keys($x)) . ') VALUES (' . rtrim(str_repeat('?,', count($x)), ',') . ')')->execute(array_values($x)); return (int)$db->lastInsertId(); };
$deal = function (int $l, ?int $o, string $st = 'open') use ($db, $wid): int { $db->prepare("INSERT INTO crm_deals (workspace_id, lead_id, owner_id, title, value, status, closed_at) VALUES (?, ?, ?, 'Deal', 100, ?, IF(? = 'open', NULL, NOW()))")->execute([$wid, $l, $o, $st, $st]); return (int)$db->lastInsertId(); };
$task = function (?int $l, ?int $u, string $t) use ($db, $wid): int { $db->prepare('INSERT INTO crm_tasks (workspace_id, lead_id, user_id, title, due_at) VALUES (?, ?, ?, ?, NOW() - INTERVAL 1 HOUR)')->execute([$wid, $l, $u, $t]); return (int)$db->lastInsertId(); };
$one = function (string $q) use ($db) { return $db->query($q)->fetchColumn(); };
$own = function (int $l) use ($one) { return (int)$one("SELECT owner_id FROM crm_leads WHERE id = $l"); };

/* ---- 1. كل صفحة وكل طلب ajax: لا يظهر عميل الزميل، ولا غير المسند بعد إخفائه ---- */
$mine = $lead('Zmine Co', $A[0], ['company' => 'Zjoint', 'next_at' => date('Y-m-d H:i:s', time() - 3600)]); $peer = $lead('Zpeer Co', $B[0], ['company' => 'Zjoint', 'next_at' => date('Y-m-d H:i:s', time() - 3600), 'next_note' => 'Zpeernote', 'email' => 'zp@peer.test', 'note' => 'Zpeernote']);
$free = $lead('Zfree Co', null, ['company' => 'Zjoint', 'stage' => 'won', 'won_at' => date('Y-m-d H:i:s'), 'deal_value' => 5]); $dp = $deal($peer, $B[0]); $df = $deal($free, null, 'won');
$task($peer, $B[0], 'Zpeertask'); $db->exec("INSERT INTO crm_acts (workspace_id, lead_id, user_id, kind, body) VALUES ($wid, $peer, {$B[0]}, 'note', 'Zpeeract')");
$do($O, ['action' => 'sla_save', 'mins' => 60, 'hide' => '1']); $is('hide is on', $one("SELECT value FROM settings WHERE name = 'crm_free_mgr_$wid'"), '1');
$day = fmt_date(date('Y-m-d H:i:s'), 'Y-m-d'); $leak = []; $seen = [];
foreach (['prospects', 'prospects&ajax=rows', 'prospects&q=Z', 'prospects&ajax=due', 'prospects&ajax=dups', 'prospects&ajax=fresh', 'prospects&ajax=pick&q=Z', 'prospects&ajax=queue', "prospects&ajax=net&id=$mine", "prospects&ajax=lead&id=$mine", "prospects&ajax=lead&id=$peer", "prospects&ajax=card&id=$peer", "prospects&ajax=peek&id=$peer", "prospects&ajax=journey&id=$peer", "prospects&ajax=acts&id=$peer", 'crm_leads', "crm_leads&lead=$peer", 'crm_leads&export=1', 'crm_reports', 'crm_reports&ajax=leads&q=Z', 'crm_brief', 'crm_capture&ajax=amb&first=1', 'search&q=Zpeer', 'search&q=Zfree', 'dashboard', 'dashboard&ajax=sales', "dashboard&ajax=sales_day&d=$day", 'alerts', "crm_doc&deal=$dp", "quote&deal=$dp", 'crm'] as $u) {
    $c = (string)preg_replace('/(value|data-q|placeholder)="[^"]*"/', '', $web($O[1], 'p=' . $u)); if (preg_match('/Zpeer|Zfree/', $c)) $seen[] = $u;
    $h = $web($A[1], 'p=' . $u); $h = preg_replace('/(value|data-q|placeholder)="[^"]*"/', '', $h); $x = array_values(array_filter(['Zpeer Co', 'Zpeernote', 'Zpeertask', 'Zpeeract', 'zp@peer', 'Zfree Co'], function ($s) use ($h) { return str_contains($h, $s); })); if ($x) $leak[$u] = $x; if (preg_match('/SQLSTATE|Fatal error|Warning:/', $h)) $leak[$u][] = 'error'; }
$is('the owner sees them, so the check is real', count($seen) > 14, true); $is('no page shows a teammate or hidden lead', $leak, []);
$xp = function (array $u) use ($web, $mine, $peer, $free) { $h = $web($u[1], 'p=prospects', ['action' => 'export', 'sel' => "$mine,$peer,$free", '_csrf' => $u[2]]); return [str_contains($h, 'Zmine'), str_contains($h, 'Zpeer'), str_contains($h, 'Zfree')]; }; $is('export holds own leads only', [$xp($O), $xp($A)], [[true, true, true], [true, false, false]]);
// أدوات الربط بصلاحيات البائع نفسه
$mcp = function (int $u, string $t, array $a) use ($wid) { return ai_as_workspace($wid, function () use ($u, $t, $a) { $GLOBALS['__mcp_uid'] = $u; try { return mcp_as_actor(['crm.view'], function () use ($t, $a) { return json_encode(mcp_call_run($t, $a, 'read,write'), JSON_UNESCAPED_UNICODE); }); } finally { unset($GLOBALS['__mcp_uid']); } }); };
$x = ''; foreach ([['crm_list_leads', []], ['crm_get_lead', ['lead_id' => $peer]], ['crm_get_lead', ['lead_id' => $free]], ['daily_brief', []], ['ext_wa_leads', []]] as [$t, $a]) $x .= $mcp($A[0], $t, $a); $is('connector tools show own leads only', [str_contains($mcp($B[0], 'crm_list_leads', []), 'Zpeer'), (bool)preg_match('/Zpeer|Zfree/', $x)], [true, false]);
$mcp($A[0], 'crm_move_stage', ['lead_id' => $peer, 'stage' => 'won']); $mcp($A[0], 'crm_log_activity', ['lead_id' => $peer, 'kind' => 'note', 'body' => 'x', 'next_at' => '2030-01-01 10:00']); $is('connector tools cannot edit it', $one("SELECT CONCAT(stage, next_at < NOW()) FROM crm_leads WHERE id = $peer"), 'new1');

$is('view-all: search finds a teammate lead', str_contains($web($V[1], 'p=search&q=Zpeer'), 'Zpeer Co'), true);

/* ---- 2. عرض السعر ومستنده ---- */
$is('hidden lead: quote page is closed', [$web($A[1], "p=quote&deal=$df") !== '' ? $GLOBALS['code'] : 0], [404]);
$web($A[1], "p=crm_doc&deal=$df"); $is('hidden lead: document is closed', $GLOBALS['code'], 404);
$doc = json_encode(['rows' => [['X', 1, 9]], 'txt' => ['no' => 'Q1'], 'tax' => 0, 'cur' => 'SAR', 'rev' => 0]);
$r = $js($web($V[1], "p=crm_doc&deal=$dp", ['doc' => $doc, '_csrf' => $V[2]])); $is('view-all cannot save a document', [$r['ok'] ?? null, $one("SELECT COUNT(*) FROM settings WHERE name = 'crm_doc_$dp'")], [false, 0]);

/* ---- 3. التسجيل الصوتي لعميل مخفي ---- */
$vd = media_dir($wid) . '/voice'; @mkdir($vd, 0777, true); $vf = $free . '_0123456789abcdef.webm'; file_put_contents("$vd/$vf", 'voice'); $web($A[1], 'p=crm_leads&voice=' . $vf); $is('hidden lead: voice note is closed', $GLOBALS['code'], 404);
$vf = $peer . '_0123456789abcdef.webm'; file_put_contents("$vd/$vf", 'voice'); $web($A[1], 'p=crm_leads&voice=' . $vf); $is('teammate voice note is closed', $GLOBALS['code'], 404); $web($V[1], 'p=crm_leads&voice=' . $vf); $is('view-all hears it', $GLOBALS['code'], 200);

/* ---- 4. لا تعديل على عميل الزميل ---- */
$t0 = $task($peer, null, 'Zloose'); $snap = function () use ($db, $peer) { return $db->query("SELECT name, stage, owner_id, tags, note, email, phone, deal_value FROM crm_leads WHERE id = $peer")->fetch(PDO::FETCH_ASSOC); }; $s0 = $snap();
foreach ([$A, $V] as $u) { foreach ([['action' => 'save', 'id' => $peer, 'name' => 'H'], ['action' => 'stage', 'id' => $peer, 'stage' => 'won'], ['action' => 'pin', 'id' => $peer], ['action' => 'bulk', 'op' => 'tag', 'tag' => 'x', 'ids' => [$peer]], ['action' => 'bulk', 'op' => 'owner', 'owner' => $u[0], 'ids' => [$peer]], ['action' => 'deal_save', 'id' => $peer, 'title' => 'x', 'value' => 1], ['action' => 'task_add', 'lead' => $peer, 'title' => 'x'], ['action' => 'merge', 'a' => $mine, 'b' => $peer, 'keep' => $mine], ['action' => 'delete', 'id' => $peer]] as $d) $do($u, $d);
    foreach ([['action' => 'log', 'id' => $peer, 'kind' => 'note', 'body' => 'x'], ['action' => 'edit', 'id' => $peer, 'name' => 'H'], ['action' => 'field', 'id' => $peer, 'f' => 'value', 'v' => 7], ['action' => 'contact', 'id' => $peer, 'email' => 'h@h.test']] as $d) $do($u, $d, 'prospects'); }
$is('teammate lead untouched', $snap(), $s0); $r = $do($A, ['action' => 'task_add', 'title' => 'own']); $is('task list names no teammate lead', in_array('Zpeer Co', array_column($r['tasks'] ?? [], 'lead_name'), true), false); $r = $do($A, ['action' => 'task_done', 'task' => $t0]); $is('unassigned task on a teammate lead', [$r['ok'] ?? null, $one("SELECT done_at IS NULL FROM crm_tasks WHERE id = $t0")], [false, 1]);

/* ---- 5. الطلب ---- */
$ask = function (int $l, array $from, int $to) use ($do, $one) { $r = $do($from, ['action' => 'move_ask', 'id' => $l, 'to' => $to, 'why' => 'reason']); return (int)($r['mv']['req']['id'] ?? 0); };
$both = function (array $q) use ($mk, $js) { $m = curl_multi_init(); $cs = []; foreach ($q as [$u, $d]) { $c = $mk($u[1], 'p=crm_leads', $d + ['_csrf' => $u[2]]); curl_multi_add_handle($m, $c); $cs[] = $c; } do { curl_multi_exec($m, $on); curl_multi_select($m, 0.05); } while ($on); return array_map(function ($c) use ($js) { return $js((string)curl_multi_getcontent($c)) + ['raw' => mb_substr((string)curl_multi_getcontent($c), 0, 200)]; }, $cs); };
$odd = []; for ($i = 0; $i < 15; $i++) { $l = $lead("Race$i", $A[0]); $rid = $ask($l, $A, $B[0]); $r = $both([[$O, ['action' => 'move_decide', 'id' => $l, 'rid' => $rid, 'yes' => 1]], [$M, ['action' => 'move_decide', 'id' => $l, 'rid' => $rid, 'yes' => 0]]]); $okN = count(array_filter($r, function ($x) { return !empty($x['ok']); })); $st = $one("SELECT status FROM crm_moves WHERE id = $rid"); if ($okN !== 1 || ($st === 'ok') !== ($own($l) === $B[0]) || !isset($r[0]['ok'], $r[1]['ok'])) $odd[] = [$okN, $st, $own($l), $r[0]['raw'], $r[1]['raw']]; }
$is('two decisions at once: one wins', $odd, []);
$odd = []; for ($i = 0; $i < 25; $i++) { $l = $lead("Dead$i", $A[0]); $task($l, $A[0], 'w'); $rid = $ask($l, $A, $B[0]); $r = $both([[$O, ['action' => 'move_decide', 'id' => $l, 'rid' => $rid, 'yes' => 1]], [$M, ['action' => 'bulk', 'op' => 'owner', 'owner' => $M[0], 'ids' => [$l]]]]); $w = $own($l); $t = (int)$one("SELECT user_id FROM crm_tasks WHERE lead_id = $l"); if (!isset($r[0]['ok'], $r[1]['ok']) || $t !== $w) $odd[] = ['owner' => $w, 'task' => $t, $r[0]['raw'], $r[1]['raw']]; }
$is('approval against direct transfer: clean answers, tasks follow the owner', [count($odd), $odd[0] ?? null], [0, null]);
$l = $lead('Gone', $A[0]); $rid = $ask($l, $A, $B[0]); $db->exec("UPDATE crm_leads SET owner_id = {$M[0]} WHERE id = $l"); $r = $do($O, ['action' => 'move_decide', 'id' => $l, 'rid' => $rid, 'yes' => 1]); $is('owner changed: old request is refused', [$r['ok'] ?? null, $own($l)], [false, $M[0]]);
$l = $lead('Del', $A[0]); $rid = $ask($l, $A, $B[0]); $tr = (int)($do($O, ['action' => 'delete', 'id' => $l])['trash'] ?? 0); $r = $do($O, ['action' => 'move_decide', 'id' => $l, 'rid' => $rid, 'yes' => 1]); $is('deleted lead: refused, nothing breaks', [$r['ok'] ?? null, $tr > 0], [false, true]);
$is('deleted lead: list still opens', (bool)preg_match('/SQLSTATE|Fatal|Warning:/', $web($O[1], 'p=prospects&stat=moves')), false); 

/* ---- 6. النقل الآلي عند تأخر الرد ---- */
$l = $lead('Slow', $A[0], ['created_at' => date('Y-m-d H:i:s', time() - 5 * 3600)]); $task($l, $A[0], 'follow'); $deal($l, $A[0]); $rid = $ask($l, $A, $B[0]);
save_setting('crm_sla_' . $wid, json_encode(['mins' => 0, 'move_hours' => 1, 'idle' => 0])); save_setting('crm_sla_since_' . $wid, date('Y-m-d H:i:s', time() - 6 * 3600)); $web($O[1], 'p=crm_leads'); ai_as_workspace($wid, function () { crm_sla_tick(); }); $w = $own($l);
$is('auto move carries tasks, deals and the request', [$w !== $A[0], (int)$one("SELECT user_id FROM crm_tasks WHERE lead_id = $l") === $w, (int)$one("SELECT owner_id FROM crm_deals WHERE lead_id = $l") === $w, $one("SELECT status FROM crm_moves WHERE id = $rid")], [true, true, true, 'gone']); save_setting('crm_sla_' . $wid, json_encode(['mins' => 0, 'move_hours' => 0, 'idle' => 0]));

/* ---- 7. تراجع بعد نقل جماعي: بالطلب الذي ترسله الواجهة ---- */
$undo = function (array $r, int $was, array $u) use ($do) { return $do($u, ['action' => 'move_undo', 'was' => $was, 'back' => json_encode($r['back'] ?? [])]); };
$l1 = $lead('U1', $A[0]); $l2 = $lead('U2', null); $ta = $task($l1, $A[0], 'a'); $tb = $task($l1, $B[0], 'b'); $tn = $task($l2, null, 'n'); $d2 = $deal($l2, null);
$r = $do($O, ['action' => 'bulk', 'op' => 'owner', 'owner' => $B[0], 'ids' => [$l1, $l2]]); $is('seller cannot undo a transfer', [$undo($r, $B[0], $A)['ok'] ?? null, $own($l1)], [false, $B[0]]); $undo($r, $B[0], $O);
$is('undo: owners back', [$own($l1), $own($l2)], [$A[0], 0]); $is('undo: tasks back to whoever had them', [(int)$one("SELECT user_id FROM crm_tasks WHERE id = $ta"), (int)$one("SELECT user_id FROM crm_tasks WHERE id = $tb"), (int)$one("SELECT COALESCE(user_id, 0) FROM crm_tasks WHERE id = $tn")], [$A[0], $B[0], 0]); $is('undo: deal back', (int)$one("SELECT COALESCE(owner_id, 0) FROM crm_deals WHERE id = $d2"), 0);
$l = $lead('U3', $A[0]); $r = $do($O, ['action' => 'bulk', 'op' => 'owner', 'owner' => $B[0], 'ids' => [$l]]); $do($M, ['action' => 'bulk', 'op' => 'owner', 'owner' => $M[0], 'ids' => [$l]]); $undo($r, $B[0], $O); $is('undo does not cancel a later transfer', $own($l), $M[0]);

/* ---- 8. زميل غادر الشركة ---- */
$l = $lead('Left', $A[0]); $rid = $ask($l, $A, $B[0]); $l4 = $lead('U4', $B[0]); $r4 = $do($O, ['action' => 'bulk', 'op' => 'owner', 'owner' => $A[0], 'ids' => [$l4]]); $db->exec("DELETE FROM workspace_users WHERE workspace_id = $wid AND user_id = {$B[0]}");
$r = $do($O, ['action' => 'move_decide', 'id' => $l, 'rid' => $rid, 'yes' => 1]); $is('target left: refused with a reason', [$r['ok'] ?? null, ($r['error'] ?? '') !== '', $own($l)], [false, true, $A[0]]); $r = $do($O, ['action' => 'move_decide', 'id' => $l, 'rid' => $rid, 'yes' => 1, 'to' => $M[0]]); $is('another teammate can be chosen', [$r['ok'] ?? null, $own($l)], [true, $M[0]]);
$u4 = $undo($r4, $A[0], $O); $is('undo to someone who left: skipped and counted', [$u4['done'] ?? null, $u4['skip'] ?? null, $own($l4)], [0, 1, $A[0]]);
echo $bad ? "$bad of $n failed\n" : "OK crm isolation: $n checks\n"; exit($bad ? 1 : 0);
