<?php
// أرقام المبيعات والعمولة وهدف الصفقات من مصدر واحد. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
require_once __DIR__ . '/ed_role.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require $f;
$base = getenv('TEST_BASE2'); $mock = getenv('ZERNIO_BASE'); $bad = 0; $n = 0; $jar = tempnam(sys_get_temp_dir(), 'jar');
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$web = function (string $q, ?array $post = null, bool $follow = true) use ($base, $jar) {
    $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 40];
    if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)];
    curl_setopt_array($c, $o); return html_entity_decode((string)curl_exec($c), ENT_QUOTES);
};
$csrf = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$db = db(); $mail = 'cont' . getmypid() . '@test.invalid';
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Safe', ?, ?, 'user')")->execute([$mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Safe', ?, 'approved', 'active', NOW())")->execute([$uid]); $wid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $uid]);
save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']);
$w = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch(); $GLOBALS['__ws_override'] = $w;
$web('p=pref&lang=ar'); // النصوص المفحوصة بالعربية
$web('p=login', ['_csrf' => $csrf($web('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']);
$t = $csrf($web('p=crm_reports')); $is('page opens', $t !== '', true);
$do = function (string $p, array $a) use ($web, &$t) { $r = $web('p=' . $p, $a + ['_csrf' => $t]); $i = strpos($r, '{'); return $i === false ? [] : (json_decode(substr($r, $i), true) ?: []); };
$one = function (string $q) use ($db) { return $db->query($q)->fetch(PDO::FETCH_NUM); };

$lead = function (array $x) use ($db, $wid, $uid) { $x += ['name' => 'L', 'stage' => 'new', 'source' => 'manual', 'pipeline' => 'sales', 'owner_id' => $uid, 'created_at' => date('Y-m-d H:i:s', strtotime('-70 days'))]; $x['workspace_id'] = $wid; $db->prepare('INSERT INTO crm_leads (' . implode(',', array_keys($x)) . ') VALUES (' . implode(',', array_fill(0, count($x), '?')) . ')')->execute(array_values($x)); return (int)$db->lastInsertId(); };
$deal = function (int $l, float $v, string $s = 'won', ?string $at = null) use ($db, $wid, $uid) { $db->prepare('INSERT INTO crm_deals (workspace_id, lead_id, owner_id, title, value, status, closed_at) VALUES (?, ?, ?, "d", ?, ?, ?)')->execute([$wid, $l, $uid, $v, $s, $s === 'open' ? null : ($at ?: date('Y-m-d H:i:s'))]); crm_deals_rollup($l); return (int)$db->lastInsertId(); };
[$mf, $mt] = crm_period('month'); [$pf, $pt] = crm_period('last_month'); $now = date('Y-m-d H:i:s'); $old = date('Y-m-d H:i:s', strtotime($pf) + 86400 * 5);
$tot = function (string $f, string $t) { $r = [0, 0.0]; foreach (crm_team_report($f, $t) as $x) { $r[0] += $x['won']; $r[1] += $x['value']; } return $r; };
$A = $lead(['stage' => 'won', 'won_at' => $now]); $deal($A, 1000); $deal($A, 5000, 'open'); $is('open deal is no sale', $tot($mf, $mt), [1, 1000.0]);
$B = $lead(['stage' => 'won', 'won_at' => $old]); $deal($B, 2000, 'won', $old); $deal($B, 700); $C = $lead(['stage' => 'won', 'won_at' => $now, 'deal_value' => 300]);
$is('this month', $tot($mf, $mt), [3, 2000.0]); $is('last month stays', $tot($pf, $pt), [1, 2000.0]);
save_setting('crm_comm_' . $wid, json_encode(['def' => 20])); $csv = $web('p=crm_reports&export=csv'); $is('commission in csv', strpos($csv, ',3,2000,400,') !== false, true);
// crm_reports-21: نسبة جديدة من الشهر الجاري، والماضي على نسبته إلا إن طُلب
$web('p=crm_reports', ['_csrf' => $t, 'action' => 'comm', 'def' => '10']); $c1 = $web('p=crm_reports&export=csv'); $c2 = $web('p=crm_reports&period=last_month&export=csv'); $is('commission by month', [strpos($c1, ',3,2000,200,') !== false, strpos($c2, ',1,2000,400,') !== false], [true, true]);
$web('p=crm_reports', ['_csrf' => $t, 'action' => 'comm', 'def' => '5']); $c2 = $web('p=crm_reports&period=last_month&export=csv'); $is('second change keeps past', strpos($c2, ',1,2000,400,') !== false, true);
$web('p=crm_reports', ['_csrf' => $t, 'action' => 'comm', 'def' => '30', 'all_months' => '1']); $c2 = $web('p=crm_reports&period=last_month&export=csv'); $is('all months when asked', strpos($c2, ',1,2000,600,') !== false, true);
// crm_reports-22 و23 و30: فترة مخصصة، وصفقات بأسمائها تجمع إلى رقم البطاقة
$ltz = new DateTimeZone(site_timezone()); $od = (new DateTime($old))->setTimezone($ltz)->format('Y-m-d'); $c3 = $web("p=crm_reports&period=custom&from=$od&to=$od&export=csv"); $is('custom day', strpos($c3, ',1,2000,600,') !== false, true);
$bdH = $web('p=crm_reports&period=custom&from=2026-02-31&to=2026-03-01'); $is('bad dates refused', strpos($bdH, 'تاريخ البداية') !== false, true); $is('won list', substr_count($web('p=crm_reports'), 'data-l="تاريخ الكسب"'), 3);
$is('previous month same length', (function () { [$a, $b] = crm_period('month'); [$x, $y] = crm_period_prev('month', $a, $b); return $y <= $a && $x < $y && $x === crm_period('last_month')[0]; })(), true); [$x7, $y7] = crm_period('7d'); $p7 = crm_period_prev('7d', $x7, $y7); $is('previous 7 days', [round((strtotime($x7) - strtotime($p7[0])) / 86400), $p7[1] < $y7], [7.0, true]);
$H = $lead(['stage' => 'won', 'won_at' => $now, 'pipeline' => 'hiring', 'deal_value' => 99999]); $is('hiring is no sale', $tot($mf, $mt), [3, 2000.0]);
$tz = new DateTimeZone(rp_tz($wid)); $is('goals page same number', rp_month_crm($wid, (new DateTime('now', $tz))->format('Y-m'))['won'], 3.0); $d0 = (new DateTime('first day of this month', $tz))->format('Y-m-d'); $is('report same number', rpx_crm($wid, $d0, (new DateTime('now', $tz))->format('Y-m-d'), true)['w'], 3);
// نقل العميل لا ينقل مبيعاته
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Two', ?, 'x', 'user')")->execute(['two' . $mail]); $u2 = (int)$db->lastInsertId(); $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, '" . ed_role((int)$wid) . "', 'active')")->execute([$wid, $u2]);
$db->exec("UPDATE crm_leads SET owner_id = $u2 WHERE id = $A"); $is('sale stays with seller', array_sum(array_column(crm_sales($wid, $mf, $mt, $uid), 2)), 2000.0); $is('own list', crm_sales($wid, $mf, $mt, $u2), []);
// إرجاع بالخطأ ثم إعادة
$D = $lead(['stage' => 'won', 'won_at' => $old, 'deal_value' => 50]); $act = function (int $l, string $st, string $at) use ($db, $wid) { $db->prepare("INSERT INTO crm_acts (workspace_id, lead_id, kind, body, st, created_at) VALUES (?, ?, 'stage', 'x', ?, ?)")->execute([$wid, $l, $st, $at]); };
$act($D, 'new>won', $old); $act($D, 'won>contacted', date('Y-m-d H:i:s', strtotime($old) + 3600)); $act($D, 'contacted>won', date('Y-m-d H:i:s', strtotime($old) + 7200)); $db->exec("UPDATE crm_leads SET won_at = NULL WHERE id = $D"); crm_sync_won(); $is('first win date back', $one("SELECT won_at FROM crm_leads WHERE id = $D")[0], $old);
$E = $lead(['stage' => 'won', 'won_at' => null]); $x = date('Y-m-d H:i:s', strtotime('-90 days')); $act($E, 'new>won', $x); $act($E, 'won>lost', date('Y-m-d H:i:s', strtotime('-80 days'))); $act($E, 'lost>won', $old); crm_sync_won(); $is('real second win', $one("SELECT won_at FROM crm_leads WHERE id = $E")[0], $old);
// أول صفقة على عميل له بيع مكتوب
$F = $lead(['stage' => 'won', 'won_at' => $old, 'deal_value' => 4000]); $before = $tot($pf, $pt); $r = $do('crm_leads', ['action' => 'deal_save', 'id' => $F, 'title' => 'new', 'value' => '300', 'status' => 'won']);
$is('deal saved', $r['ok'] ?? null, true); $is('earlier sale kept', $tot($pf, $pt), $before); $is('two deals', $one("SELECT COUNT(*), SUM(value) FROM crm_deals WHERE lead_id = $F"), [2, '4300.000']);
$G = $lead(['stage' => 'won', 'won_at' => $old, 'deal_value' => 60]); $before = $tot($pf, $pt); $do('crm_leads', ['action' => 'deal_save', 'id' => $G, 'title' => 'same', 'value' => '60', 'status' => 'won']); $is('same sale once', $tot($pf, $pt), $before);
$O = $lead([]); $id = $deal($O, 10, 'open'); $db->exec("UPDATE crm_leads SET owner_id = $u2 WHERE id = $O"); $do('crm_leads', ['action' => 'deal_save', 'id' => $O, 'deal' => $id, 'title' => 'd', 'value' => '10', 'status' => 'won']); $is('closer gets it', array_sum(array_column(crm_sales($wid, $mf, $mt, $u2), 2)), 10.0);
// هدف الصفقات واحد في الصفحتين
$ym = (new DateTime('now', $tz))->format('Y-m'); $db->prepare("INSERT INTO report_goals (workspace_id, month, metric, target, updated_at) VALUES (?, ?, 'won', 25, NOW())")->execute([$wid, $ym]); $is('goal read', crm_goals($ym)['team']['won'] ?? null, 25.0);
$web('p=crm_reports', ['_csrf' => $t, 'action' => 'goals', 'ym' => $ym, 'team_won' => '30', 'team_value' => '', 'team_contacts' => '']); $is('goal written', (float)$one("SELECT target FROM report_goals WHERE workspace_id = $wid AND metric = 'won'")[0], 30.0);
$h = $web('p=crm_reports'); $P = $lead(['stage' => 'won', 'won_at' => $now]); $deal($P, 9, 'open'); $h2 = $web('p=crm_reports'); $is('open won note', [strpos($h, 'وصفقاتهم ما زالت مفتوحة'), strpos($h2, 'وصفقاتهم ما زالت مفتوحة') !== false], [false, true]);
foreach (['dashboard', 'goals', 'reports', 'crm_reports&period=last_month'] as $pg) { $c = $web('p=' . $pg); $is($pg . ' opens', strlen($c) > 5000 && !preg_match('/Fatal error|Uncaught|Warning:<|<b>Warning/', $c), true); }
// قيمة العقد عند ذكر مبلغين
foreach ([['293,496,843.15 درهم (نحو 24.85 مليون دينار كويتي)', 299.7], ['1.56 مليار ريال (415 مليون دولار أمريكي)', 1560.0], ['33,000 ر.س', 0.0], ['941.35 مليون ريال', 941.4], ['استثمار في المشروع يتجاوز 1.36 مليار ريال عُماني (ليس قيمة عقد)', 0.0]] as [$v, $m]) $is('award ' . $v, abs(taws_value_sar($v, strpos($v, 'درهم') ? 'AE' : 'SA') / 1e6 - $m) < 2, true);
$is('small award', taws_value_sar('33,000 ر.س', 'SA'), 33000.0);
echo $bad ? "$bad of $n failed\n" : "OK sales: $n checks\n"; exit($bad ? 1 : 0);
