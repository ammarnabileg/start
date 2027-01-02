<?php
/**
 * عزل الشركات: شركتان، وكل سجل للأولى رقمه 900001 ونصوصه تحمل علامة. مالك الثانية يطلب كل صفحة وكل إجراء بهذا الرقم.
 * يفشل إن ظهرت العلامة في رد، أو تغيّر سجل للأولى. الصفحات والإجراءات تُستخرج من الشيفرة، فما يُضاف لاحقًا يُفحص وحده.
 * يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع. TENANT_PART=1/4 يقسمه أجزاء تعمل معًا، كل جزء على قاعدته.
 */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $db = db(); $bad = 0; $X = 900001; $MK = 'ZQLEAK7'; $pw = 'Safe-pass-1'; $dbg = getenv('TENANT_DEBUG');
[$part, $of] = array_map('intval', explode('/', getenv('TENANT_PART') ?: '1/1'));
/* صفحات بلا شركة أو تُنهي الجلسة أو تستقبل من خارج المنصة بتوقيعها */
$skip = '/^(logout|cron|mcp|link_api|partner_api|impersonate_stop|preview_exit|not_found|manifest|appicon|sitemap|.*_hook|login|register|forgot|reset|email_change|pref|home|ext_app|ext_privacy|admin.*|system|styleguide)$/';
$pages = array_values(array_filter(array_map(function ($f) { return basename($f, '.php'); }, glob(__DIR__ . '/../pages/*.php')), function ($p) use ($skip) { return !preg_match($skip, $p); }));

/* ---------- ما تقرؤه كل صفحة وما تقارنه ---------- */
$fn = []; foreach (array_merge(glob(__DIR__ . '/../*.php'), glob(__DIR__ . '/../modules/*.php')) as $f) { $s = (string)file_get_contents($f); $parts = preg_split('/^function\s+(?=[a-z_0-9]+\s*\()/mi', $s); array_shift($parts); foreach ($parts as $b) if (preg_match('/^([a-z_0-9]+)/i', $b, $m)) $fn[strtolower($m[1])] = $b; }
$src = function (string $p) use ($fn): string {
    $s = (string)file_get_contents(__DIR__ . '/../pages/' . $p . '.php'); $o = $s; $seen = [];
    for ($d = 0, $cur = $s; $d < 2; $d++) { preg_match_all('/\b([a-z_0-9]+)\s*\(/i', $cur, $m); $cur = ''; foreach (array_unique($m[1]) as $n) { $n = strtolower($n); if (isset($fn[$n]) && !isset($seen[$n])) { $seen[$n] = 1; if (preg_match('/\$_(POST|GET|REQUEST)/', $fn[$n])) { $cur .= $fn[$n]; } } } $o .= $cur; }
    return $o;
};
$plan = []; foreach ($pages as $p) {
    $s = $src($p);
    preg_match_all('/\$_(?:POST|GET|REQUEST)(?:\[|,\s*)[\'"]([a-zA-Z_][a-zA-Z0-9_]{0,30})[\'"]/', $s, $m); $pr = array_values(array_diff(array_unique($m[1]), ['p', '_csrf', '_ws', 'action', 'act', 'ajax', 'do', 'op', 'embed', 'lang', 'theme']));
    preg_match_all('/(?:===?\s*|case\s+)[\'"]([a-z][a-z_0-9]{1,24})[\'"]/', $s, $m1); preg_match_all('/in_array\([^;]{0,90}?\[((?:\s*[\'"][a-z_0-9]+[\'"]\s*,?)+)\]/', $s, $m2); preg_match_all('/[\'"]([a-z][a-z_0-9]{1,24})[\'"]/', implode(' ', $m2[1]), $m3);
    $plan[$p] = [$pr, array_values(array_unique(array_merge($m1[1], $m3[1])))];
}

/* ---------- الشركتان ---------- */
$hash = password_hash($pw, PASSWORD_DEFAULT); $mail = 'tb' . getmypid() . '@test.invalid';
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('owner b', ?, ?, 'user')")->execute([$mail, $hash]); $B = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('company b', ?, 'approved', 'active', NOW())")->execute([$B]); $WB = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$WB, $B]);
save_connector($db, $WB, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']);
$db->prepare("INSERT INTO users (id, name, email, password_hash, role) VALUES (?, ?, ?, ?, 'user')")->execute([$X, $MK . ' owner', strtolower($MK) . '@test.invalid', $hash]);
$db->prepare("INSERT INTO workspaces (id, name, created_by, approval_status, sub_status, reviewed_at) VALUES (?, ?, ?, 'approved', 'active', NOW())")->execute([$X, $MK . ' company', $X]);
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$X, $X]);
save_setting('wa_skip_' . $B, '1');
/** إصلاح حساب الثانية وشركتها إن غيّرتهما الإجراءات نفسها */
$fix = function () use ($db, $B, $WB, $hash, $mail) {
    $db->prepare("UPDATE users SET password_hash = ?, email = ?, status = 'active' WHERE id = ?")->execute([$hash, $mail, $B]); $db->prepare("UPDATE workspaces SET approval_status = 'approved', sub_status = 'active' WHERE id = ?")->execute([$WB]);
    $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active') ON DUPLICATE KEY UPDATE role = 'owner', status = 'active'")->execute([$WB, $B]); $db->exec('DELETE FROM login_attempts');
};

/* ---------- الطلبات: عدة جلسات للمستخدم نفسه تعمل معًا ---------- */
$N = 6; $S = []; $req = function (int $i, array $r) use ($base, &$S) {
    $c = curl_init($base . '/index.php?' . $r[0]); $h = ['Accept: text/html,application/json;q=0.9', 'Accept-Language: en']; $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $S[$i]['jar'], CURLOPT_COOKIEJAR => $S[$i]['jar'], CURLOPT_TIMEOUT => 25, CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => $r[1] === null, CURLOPT_MAXREDIRS => 4];
    if ($r[1] !== null) { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = http_build_query($r[1] + ['_csrf' => $S[$i]['tok']]); $h[] = 'X-CSRF-Token: ' . $S[$i]['tok']; } $o[CURLOPT_HTTPHEADER] = $h; curl_setopt_array($c, $o); return $c;
};
$login = function (int $i, string $m) use (&$S, $req, $pw, $db) {
    $db->exec('DELETE FROM login_attempts'); if (!isset($S[$i])) $S[$i] = ['jar' => tempnam(sys_get_temp_dir(), 'tj'), 'tok' => '']; else { file_put_contents($S[$i]['jar'], ''); $S[$i]['tok'] = ''; }
    $t = function (string $h) { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $x) || preg_match('/csrf-token" content="([^"]+)"/', $h, $x) ? $x[1] : ''; };
    $c = $req($i, ['p=login', null]); $h = (string)curl_exec($c); curl_close($c); $S[$i]['tok'] = $t($h); $c = $req($i, ['p=login', ['email' => $m, 'password' => $pw]]); curl_exec($c); curl_close($c);
    $c = $req($i, ['p=account', null]); $h = (string)curl_exec($c); curl_close($c); $S[$i]['tok'] = $t($h); return strpos($h, $m) !== false;
};
$run = function (array $list, callable $on) use (&$S, $N, $req) {
    $mh = curl_multi_init(); $act = []; $free = range(0, $N - 1); $i = 0; $n = count($list);
    while ($i < $n || $act) {
        while ($free && $i < $n) { $k = array_pop($free); $c = $req($k, $list[$i]); curl_multi_add_handle($mh, $c); $act[(int)$c] = [$k, $list[$i++], $c]; }
        curl_multi_exec($mh, $go); curl_multi_select($mh, 0.5);
        while ($d = curl_multi_info_read($mh)) { $c = $d['handle']; [$k, $r] = $act[(int)$c]; unset($act[(int)$c]); $on($r, (string)curl_multi_getcontent($c), curl_getinfo($c), $k); curl_multi_remove_handle($mh, $c); curl_close($c); $free[] = $k; }
    }
};
for ($i = 0; $i < $N; $i++) if (!$login($i, $mail)) { echo "FAIL login\n"; exit(1); }
$run(array_map(function ($p) { return ['p=' . $p, null]; }, $pages), function () {}); $fix(); // جداول تُنشأ عند أول فتح

/* ---------- سجل للأولى في كل جدول يخص شركة ---------- */
$db->exec('SET FOREIGN_KEY_CHECKS = 0'); $db->exec("SET SESSION sql_mode = ''"); $own = []; $fail = [];
$cols = []; foreach ($db->query('SELECT * FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION')->fetchAll() as $c) $cols[$c['TABLE_NAME']][$c['COLUMN_NAME']] = $c;
foreach ($cols as $t => $cs) {
    if (!isset($cs['workspace_id']) || in_array($t, ['workspace_users'], true)) continue; $own[] = $t; $f = []; $v = [];
    foreach ($cs as $n => $c) {
        if (strpos((string)$c['EXTRA'], 'GENERATED') !== false) continue; $ty = $c['DATA_TYPE']; $len = (int)$c['CHARACTER_MAXIMUM_LENGTH'];
        if ($n === 'workspace_id' || (preg_match('/(^|_)(id|by)$/', $n) && in_array($ty, ['int', 'bigint', 'mediumint'], true))) $x = $X;
        elseif (in_array($ty, ['int', 'bigint', 'smallint', 'mediumint', 'tinyint', 'decimal', 'float', 'double'], true)) $x = preg_match('/(_at|until|due|time)$/', $n) && $ty === 'bigint' ? time() : 1;
        elseif ($ty === 'enum') { preg_match("/'([^']*)'/", $c['COLUMN_TYPE'], $m); $x = $m[1]; } elseif ($ty === 'set') $x = '';
        elseif (in_array($ty, ['datetime', 'timestamp'], true)) $x = preg_match('/delet|trash|remov|expire_done/', $n) ? null : gmdate('Y-m-d H:i:s', preg_match('/expire|until/', $n) ? time() + 864000 : time()); elseif ($ty === 'date') $x = gmdate('Y-m-d'); elseif ($ty === 'time') $x = '10:00:00';
        elseif (preg_match('/(^|_)(id|ref)$/', $n)) $x = (string)$X; elseif ($n === 'status' || $n === 'state') $x = trim((string)$c['COLUMN_DEFAULT'], "'") ?: 'active'; elseif (strpos((string)$c['COLUMN_TYPE'], 'json') !== false) $x = json_encode([$MK]);
        elseif ($len && $len < 12) $x = '1'; else $x = $ty === 'longtext' || $ty === 'mediumtext' ? json_encode(['title' => $MK, 'name' => $MK, 'text' => $MK]) : $MK . ' ' . substr($n, 0, max(0, min(20, $len - 8)));
        $f[] = "`$n`"; $v[] = $x;
    }
    try { $db->prepare("REPLACE INTO `$t` (" . implode(',', $f) . ') VALUES (' . implode(',', array_fill(0, count($f), '?')) . ')')->execute($v); } catch (Throwable $e) { $fail[] = $t . ': ' . mb_substr($e->getMessage(), 0, 90); }
}
// إعدادات تُحفظ باسم ينتهي برقم الشركة أو المستخدم
foreach ($db->query("SELECT name FROM settings")->fetchAll(PDO::FETCH_COLUMN) as $n) if (preg_match('/^(.+_)(\d+)$/', $n, $m) && in_array((int)$m[2], [$WB, $B], true)) $db->prepare('INSERT IGNORE INTO settings (name, value) VALUES (?, ?)')->execute([$m[1] . $X, json_encode(['x' => $MK])]);
/** بصمة كل سجلات الأولى بالأعمدة الموجودة الآن: عمود يضيفه ترحيل أثناء الاختبار ليس تغييرًا من الشركة الثانية */
$cl = []; foreach ($own as $t) $cl[$t] = implode(', ', array_map(function ($c) { return "`$c`"; }, array_keys($cols[$t])));
$snap = function () use ($db, $own, $X, $cl) {
    $o = []; foreach ($own as $t) { $r = $db->query("SELECT {$cl[$t]} FROM `$t` WHERE workspace_id = $X ORDER BY 1, 2")->fetchAll(PDO::FETCH_ASSOC); $o[$t] = md5(json_encode($r, JSON_INVALID_UTF8_SUBSTITUTE)); }
    foreach ([['workspaces', "id = $X"], ['users', "id = $X"], ['workspace_users', "workspace_id = $X"], ['settings', "name LIKE '%\\_$X'"]] as [$t, $w]) $o[$t] = md5(json_encode($db->query("SELECT * FROM `$t` WHERE $w ORDER BY 1, 2")->fetchAll(PDO::FETCH_ASSOC), JSON_INVALID_UTF8_SUBSTITUTE)); return $o;
};

/* ---------- الهجوم ---------- */
$mk = function (string $p) use ($plan, $X): array {
    [$pr, $lit] = $plan[$p]; $one = array_fill_keys($pr, (string)$X); $arr = []; foreach ($pr as $k) $arr[$k] = preg_match('/(ids|s)$/', $k) ? [(string)$X] : (string)$X; $r = [['p=' . $p, null]];
    foreach (array_chunk($pr, 1) as $c) $r[] = ['p=' . $p . '&' . http_build_query([$c[0] => $X]), null];
    foreach (array_merge([''], $lit) as $a) {
        $sel = $a === '' ? [] : ['action' => $a, 'act' => $a, 'do' => $a, 'op' => $a];
        $r[] = ['p=' . $p . '&' . http_build_query(($a === '' ? [] : ['ajax' => $a]) + $one), null]; $r[] = ['p=' . $p, $sel + $one]; $r[] = ['p=' . $p, $sel + $arr]; if ($a !== '') $r[] = ['p=' . $p . '&ajax=' . $a . '&id=' . $X, ['ajax' => $a] + $arr];
    }
    return $r;
};
$only = array_filter(explode(',', (string)getenv('TENANT_ONLY'))); // أسماء صفحات لإعادة فحصها وحدها
$mine = array_values(array_filter($pages, function ($p) use ($pages, $part, $of, $only) { return $only ? in_array($p, $only, true) : array_search($p, $pages, true) % $of === $part - 1; }));
$rows = function () use ($db, $own, $X) { $o = []; foreach ($own as $t) foreach ($db->query("SELECT * FROM `$t` WHERE workspace_id = $X LIMIT 20")->fetchAll(PDO::FETCH_ASSOC) as $i => $r) foreach ($r as $k => $v) $o["$t#$i.$k"] = $v; return $o; }; $r0 = $dbg ? $rows() : [];
$s0 = $snap(); $cnt = 0; $codes = []; $leak = []; $chg = []; $lost = 0;
foreach ($mine as $p) {
    $list = $mk($p); $cnt += count($list);
    $run($list, function ($r, $h, $i, $k) use (&$leak, &$codes, &$lost, $MK, $p) {
        $codes[$i['http_code']] = ($codes[$i['http_code']] ?? 0) + 1; $w = ($r[1] === null ? 'GET ' : 'POST ') . substr($r[0], 0, 120) . ($r[1] === null ? '' : ' ' . ($r[1]['action'] ?? $r[1]['ajax'] ?? ''));
        if (stripos($h, $MK) !== false) $leak[$p][] = $w . ' … ' . preg_replace('/\s+/', ' ', substr($h, max(0, stripos($h, $MK) - 70), 110)); if ($i['http_code'] === 401 || strpos((string)$i['redirect_url'], 'p=login') !== false) $lost++;
        if ($i['http_code'] >= 500) $codes['500 ' . $w] = 1;
    });
    $s1 = $snap(); foreach ($s1 as $t => $v) if ($v !== $s0[$t]) $chg[$p][] = $t; $s0 = $s1; $fix();
    if ($dbg && isset($chg[$p])) { $r1 = $rows(); foreach ($r1 + $r0 as $k => $_) if (($r0[$k] ?? null) !== ($r1[$k] ?? null)) echo "  $p: $k: " . mb_substr(json_encode($r0[$k] ?? 'none', JSON_UNESCAPED_UNICODE), 0, 90) . ' => ' . mb_substr(json_encode($r1[$k] ?? 'gone', JSON_UNESCAPED_UNICODE), 0, 90) . "\n"; $r0 = $r1; }
    for ($i = 0; $i < $N; $i++) { $c = $req($i, ['p=account', null]); $h = (string)curl_exec($c); curl_close($c); if (strpos($h, $mail) === false) $login($i, $mail); }
}
foreach ($leak as $p => $l) { $bad++; echo "FAIL leak on $p (" . count($l) . '): ' . implode("\n     ", array_slice($l, 0, $dbg ? 20 : 3)) . "\n"; }
foreach ($chg as $p => $l) { $bad++; echo "FAIL $p changed another company: " . implode(', ', $l) . "\n"; }

/* ---------- برهان أن الاختبار يرى: مالك الأولى بالطلبات نفسها يرى العلامة وتتغير سجلاته ---------- */
$seen = 0; for ($i = 0; $i < $N; $i++) $login($i, strtolower($MK) . '@test.invalid'); $own1 = 0; $s0 = $snap(); $tc = [];
$sample = array_values(array_filter($mine, function ($p) { return !in_array($p, ['account', 'workspaces', 'switch', 'settings', 'team'], true); }));
foreach ($sample as $p) { $hit = false; $run(array_slice($mk($p), 0, 60), function ($r, $h) use (&$hit, $MK) { if (stripos($h, $MK) !== false) $hit = true; }); $seen += (int)$hit; }
foreach ($snap() as $t => $v) if ($v !== $s0[$t]) $tc[] = $t;
if ($seen < count($sample) / 4) { $bad++; echo "FAIL the check is blind: marker seen on $seen of " . count($sample) . " pages\n"; }
$e5 = array_filter(array_keys($codes), function ($k) { return strpos((string)$k, '500 ') === 0; }); foreach ($e5 as $k) unset($codes[$k]);
echo ($bad ? 'FAILED ' : 'ok ') . 'pages ' . count($mine) . ', requests ' . $cnt . ', tables ' . count($own) . ' (not seeded ' . count($fail) . '), codes ' . json_encode($codes) . ", session lost $lost; control: owner sees the marker on $seen/" . count($sample) . ' pages and can change ' . count($tc) . " tables\n";
if ($dbg) { echo implode("\n", $fail), "\n", implode("\n", array_slice($e5, 0, 30)), "\n"; }
exit($bad ? 1 : 0);
