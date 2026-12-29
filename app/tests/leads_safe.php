<?php
// العملاء: لا تسجيل مرتين، والبحث كلمة كلمة، والرقم الموجود لا يُضاف مرة ثانية. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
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
$db = db(); $mail = 'lead' . getmypid() . '@test.invalid';
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Safe', ?, ?, 'user')")->execute([$mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Safe', ?, 'approved', 'active', NOW())")->execute([$uid]); $wid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $uid]);
$w = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch(); $GLOBALS['__ws_override'] = $w;
$web('p=pref&lang=ar'); // النصوص المفحوصة بالعربية
$web('p=login', ['_csrf' => $csrf($web('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']);
$t = $csrf($web('p=prospects')); $is('page opens', $t !== '', true);
$do = function (string $p, array $a) use ($web, $t) { $r = $web('p=' . $p, $a + ['_csrf' => $t]); $i = strpos($r, '{'); return $i === false ? [] : (json_decode(substr($r, $i), true) ?: []); };
$a = $do('crm_leads', ['action' => 'add', 'ask' => 1, 'name' => 'Sara Alpha', 'company' => 'Beta Trading', 'phone' => '+966500000333']); $id = (int)($a['lead']['id'] ?? 0); $is('added', $id > 0, true);
$do('crm_leads', ['action' => 'add', 'ask' => 1, 'name' => 'Omar Gamma', 'phone' => '+966500000444']);
$n0 = (int)$db->query("SELECT COUNT(*) FROM crm_leads WHERE workspace_id = $wid")->fetchColumn();
// prospects-13: الرقم موجود
$r = $do('crm_leads', ['action' => 'add', 'ask' => 1, 'name' => 'Other Name', 'title' => 'CEO', 'phone' => '+966500000333']); $is('known number asks', [$r['exists'] ?? null, $r['name'] ?? null, isset($r['lead'])], [true, 'Sara Alpha', false]);
$title = function () use ($db, $id) { return $db->query("SELECT title FROM crm_leads WHERE id = $id")->fetchColumn(); }; $is('nothing changed before the answer', $title(), null);
$r = $do('crm_leads', ['action' => 'add', 'name' => 'Other Name', 'title' => 'CEO', 'phone' => '+966500000333']); $is('after yes, blanks are filled', [$r['merged'] ?? null, $title(), (int)$db->query("SELECT COUNT(*) FROM crm_leads WHERE workspace_id = $wid")->fetchColumn()], [true, 'CEO', $n0]);
// prospects-06: التسجيل مرتين
$acts = function (string $k) use ($db, $id) { return (int)$db->query("SELECT COUNT(*) FROM crm_acts WHERE lead_id = $id AND kind = " . $db->quote($k))->fetchColumn(); };
foreach (['prospects', 'crm_leads', 'prospects'] as $p) $do($p, ['action' => 'log', 'id' => $id, 'kind' => 'note', 'body' => 'same note']); $is('same note once', $acts('note'), 1);
$do('prospects', ['action' => 'log', 'id' => $id, 'kind' => 'note', 'body' => 'another']); $is('another note is kept', $acts('note'), 2);
foreach ([1, 2] as $_) $do('prospects', ['action' => 'log', 'id' => $id, 'kind' => 'call']); $is('two quick calls once', $acts('call'), 1);
$db->exec("UPDATE crm_acts SET created_at = created_at - INTERVAL 2 MINUTE WHERE lead_id = $id"); $do('prospects', ['action' => 'log', 'id' => $id, 'kind' => 'call']); $is('a later call counts', $acts('call'), 2);
// prospects-21 و22: البحث
$find = function (string $q) use ($web) { $r = $web('p=prospects&ajax=rows&page=0&q=' . rawurlencode($q)); $i = strpos($r, '"total":'); return $i === false ? -1 : (int)substr($r, $i + 8); };
foreach (['Beta Sara' => 1, 'sara beta' => 1, 'nothinghere 966' => 0, '966' => 2, '050 000 0333' => 1, 'Sara 0333' => 1, 'Omar 0333' => 0, '٠٥٠٠٠٠٠٤٤٤' => 1, '%' => 0] as $q => $want) $is("search $q", $find((string)$q), $want);
@unlink($jar); echo ($bad ? "$bad failed of $n\n" : "OK leads: $n checks\n"); exit($bad ? 1 : 0);
