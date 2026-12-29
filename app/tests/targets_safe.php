<?php
// الشركات المستهدفة: ربط العملاء بشركاتهم، والإضافة المتزامنة، وما يراه الموظف. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $db = db();
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 600) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$req = function (string $jar, string $q, ?array $post = null) use ($base) { $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40]; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]; curl_setopt_array($c, $o); return $c; };
$tok = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
if (!(int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn()) $db->exec("INSERT INTO users (name, email, password_hash, role) VALUES ('Tg first', 'tgfirst@test.invalid', 'x', 'user')"); // يعمل وحده أيضًا
$db->exec("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) SELECT 'Tg', id, 'approved', 'active', NOW() FROM users ORDER BY id LIMIT 1"); $wid = (int)$db->lastInsertId();
$user = function (string $role) use ($db, $wid, $req, $tok) { static $u = 0; $mail = "tg$role" . ++$u . "x" . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute(["Tg $role", $mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $id = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, ?, 'active')")->execute([$wid, $id, $role]); $jar = tempnam(sys_get_temp_dir(), 'jar'); curl_exec($req($jar, 'p=pref&lang=ar')); curl_exec($req($jar, 'p=login', ['_csrf' => $tok((string)curl_exec($req($jar, 'p=login'))), 'email' => $mail, 'password' => 'Safe-pass-1'])); return [$id, $jar]; };
[$oid, $oj] = $user('owner'); $db->exec("UPDATE workspaces SET created_by = $oid WHERE id = $wid"); [$eid, $ej] = $user('editor');
$GLOBALS['__ws_override'] = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch();
$lead = function (array $x) use ($db, $wid): int { $x += ['workspace_id' => $wid, 'name' => 'ZZ', 'source' => 'manual', 'stage' => 'new']; $db->prepare('INSERT INTO crm_leads (' . implode(',', array_keys($x)) . ') VALUES (' . rtrim(str_repeat('?,', count($x)), ',') . ')')->execute(array_values($x)); return (int)$db->lastInsertId(); };
$row = function (int $id) use ($db) { return $db->query("SELECT * FROM crm_leads WHERE id = $id")->fetch(PDO::FETCH_ASSOC); }; $co = function (string $d) use ($db, $wid) { return $db->query("SELECT * FROM crm_companies WHERE workspace_id = $wid AND domain = '$d'")->fetch(PDO::FETCH_ASSOC) ?: null; };
// crm-01
$a = $lead(['email' => 'ali@zzcorp-old.com']); for ($i = 0; $i < 305; $i++) $lead(['email' => "zz$i@gmail.com"]); for ($i = 0; $i < 305; $i++) $lead(['email' => "zz$i@bad.invalid"]);
$is('01 the old company is found behind 610 newer contacts', [tg_sync_inbound(), (bool)$co('zzcorp-old.com'), (int)$row($a)['company_id'] > 0], [1, true, true]);
$b = $lead(['email' => 'zzname@gmail.com', 'company' => 'ZZ Named']); tg_sync_inbound(); $is('01 a free address with a company name is still linked', (int)$row($b)['company_id'] > 0, true);
// crm-02
$t = $tok((string)curl_exec($req($oj, 'p=crm'))); $is('page opens', $t !== '', true); $js = function (string $r) { $i = strpos($r, '{"ok"'); return $i === false ? ['raw' => mb_substr(strip_tags($r), 0, 200)] : json_decode(substr($r, $i), true); };
$db->exec("INSERT INTO crm_companies (workspace_id, ext_id, name, domain, source) VALUES ($wid, 'dom:zza.com', 'ZZ A', 'zza.com', 'manual'), ($wid, 'dom:zzb.com', 'ZZ B', 'zzb.com', 'manual')"); $ca = (int)$co('zza.com')['id']; $cb = (int)$co('zzb.com')['id'];
$p = $lead(['name' => 'ZZ P', 'phone' => '+966501112233', 'company_id' => $ca, 'company' => 'ZZ A']); $before = $row($p); $add = function (int $c, array $x) use ($req, $oj, $t, $js) { return $js((string)curl_exec($req($oj, 'p=crm', $x + ['_csrf' => $t, 'action' => 'person', 'id' => $c]))); };
$r = $add($cb, ['name' => 'ZZ P', 'phone' => '+966501112233', 'email' => 'zznew@zzb.com', 'title' => 'CEO']); $is('02 refused and nothing written', [$r['ok'] ?? $r, $row($p) == $before], [false, true]);
$r = $add($ca, ['name' => 'ZZ P', 'phone' => '+966501112233', 'email' => 'zzp@zza.com']); $is('02 same company still completes the data', [$r['ok'] ?? $r, $r['merged'] ?? null, $row($p)['email']], [true, true, 'zzp@zza.com']);
// crm-11: من عضوين معًا، فلا ترتبهما جلسة واحدة
$jars = [$oj]; for ($i = 0; $i < 3; $i++) $jars[] = $user('owner')[1]; $ts = array_map(function ($j) use ($req, $tok) { return $tok((string)curl_exec($req($j, 'p=crm'))); }, $jars);
for ($k = 0; $k < 6; $k++) { $mh = curl_multi_init(); foreach ($jars as $i => $j) curl_multi_add_handle($mh, $req($j, 'p=crm', ['_csrf' => $ts[$i], 'action' => 'person', 'id' => $ca, 'name' => 'ZZ race', 'phone' => '+96650999000' . $k])); do { curl_multi_exec($mh, $on); curl_multi_select($mh, 0.05); } while ($on); }
$is('11 one contact for each number', $db->query("SELECT COUNT(*) c FROM crm_leads WHERE workspace_id = $wid AND phone LIKE '+96650999000%' GROUP BY phone")->fetchAll(PDO::FETCH_COLUMN) == array_fill(0, 6, 1), true);
// crm-08
$js((string)curl_exec($req($oj, 'p=crm', ['_csrf' => $t, 'action' => 'remove', 'id' => $cb]))); $db->exec("UPDATE crm_companies SET hidden_at = NOW() - INTERVAL 1 HOUR WHERE id = $cb"); $lead(['email' => 'zzold@zzb.com', 'created_at' => date('Y-m-d H:i:s', time() - 5 * 86400)]); tg_sync_inbound();
$g = function () use ($cb) { foreach (tg_removed() as $x) if ((int)$x['id'] === $cb) return (int)$x['back_n']; return null; }; $is('08 an older contact is no return', $g(), 0);
$lead(['email' => 'zzboss@zzb.com']); tg_sync_inbound(); $h = (string)curl_exec($req($oj, 'p=crm')); $is('08 a new contact marks the removed company', [$g(), strpos($h, 'data-returned') !== false, (int)$co('zzb.com')['hidden']], [1, true, 1]);
$js((string)curl_exec($req($oj, 'p=crm', ['_csrf' => $t, 'action' => 'restore', 'id' => $cb]))); $is('08 restore clears it', [(int)$co('zzb.com')['hidden'], $co('zzb.com')['hidden_at']], [0, null]);
// crm-09
$lead(['name' => 'ZZ secret', 'stage' => 'won', 'owner_id' => $oid, 'company_id' => $cb, 'phone' => '+966505550001', 'deal_value' => 987654]);
$of = function (?int $u) use ($cb) { foreach (tg_list($u) as $x) if ((int)$x['id'] === $cb) return $x; }; $m = $of(null); $e = $of($eid);
$is('09 employee sees the real status', [tg_status($m), tg_status($e), (int)$e['mates_n'], (int)$m['mates_n']], ['won', 'won', 1, 0]); $is('09 but only own people, numbers and value', [(int)$m['people_n'] - (int)$e['people_n'], (int)$e['phones'], (float)$e['deal_sum']], [1, 0, 0.0]);
$h = (string)curl_exec($req($ej, 'p=crm')); if (strpos($h, 'data-mk-row') !== false) $is('09 the page hides the teammate contact', [strpos($h, 'data-mates') !== false, strpos($h, 'ZZ secret') !== false, (bool)preg_match('/7,?654,?321/', $h)], [true, false, false]); else echo "note: this role cannot open the page\n";
// crm-04 إلى crm-07: 5000 شركة
$db->exec("INSERT INTO crm_companies (workspace_id, ext_id, name, domain, industry, country, city, employees, source) VALUES ($wid, 'dom:zzoldest.com', 'ZZ مؤسسة الأقدم', 'zzoldest.com', 'construction', 'SA', 'Riyadh', 7, 'manual')"); $old = (int)$db->lastInsertId();
for ($i = 0; $i < 10; $i++) { $v = []; for ($k = 0; $k < 500; $k++) { $x = $i * 500 + $k; $v[] = "($wid, 'dom:zzbig$x.com', 'ZZ Big Company $x', 'zzbig$x.com', 'banking', 'AE', 'Dubai', $x, 'ai')"; } $db->exec('INSERT INTO crm_companies (workspace_id, ext_id, name, domain, industry, country, city, employees, source) VALUES ' . implode(',', $v)); }
for ($i = 0; $i < 300; $i++) $lead(['email' => "p$i@zzbig" . ($i * 3) . '.com']);
$all = (int)$db->query("SELECT COUNT(*) FROM crm_companies WHERE workspace_id = $wid AND hidden = 0")->fetchColumn(); $rows = function (array $f, ?string $j = null) use ($req, $oj, $js) { return $js((string)curl_exec($req($j ?? $oj, 'p=crm&ajax=rows&' . http_build_query($f)))); }; $ids = function (array $r) { preg_match_all('/data-mk-row data-id="(\d+)"/', (string)($r['html'] ?? ''), $m); return array_map('intval', $m[1]); };
$db->exec("DELETE FROM settings WHERE name = 'tg_in_at_$wid'"); $t0 = microtime(true); $h = (string)curl_exec($req($oj, 'p=crm')); $sec = microtime(true) - $t0;
if (getenv('TG_TIME')) printf("page %.2fs %dKB\n", $sec, strlen($h) / 1024);
$is('04 the page is small with 5000 companies', [strlen($h) < 500000, substr_count($h, 'data-mk-row') <= 100], [true, true]); $is('07 opening the page links nothing', (int)$db->query("SELECT COUNT(*) FROM crm_leads WHERE workspace_id = $wid AND company_id IS NULL AND email LIKE 'p%@zzbig%'")->fetchColumn(), 300);
$t0 = microtime(true); $r = $js((string)curl_exec($req($oj, 'p=crm', ['_csrf' => $t, 'action' => 'sync']))); if (getenv('TG_TIME')) printf("sync %.2fs\n", microtime(true) - $t0);
$is('07 then the browser asks for it, once', [$r['ok'] ?? $r, (int)$db->query("SELECT COUNT(*) FROM crm_leads WHERE workspace_id = $wid AND company_id IS NULL AND email LIKE 'p%@zzbig%'")->fetchColumn(), (int)$db->query("SELECT COUNT(*) FROM crm_companies WHERE workspace_id = $wid AND hidden = 0")->fetchColumn()], [true, 0, $all]);
$p1 = $rows([]); $p2 = $rows(['off' => count($ids($p1)), 'max' => $p1['max']]); $is('05 the cards count every company', [$p1['counts']['_all'], $p1['counts']['ai'], $p1['counts']['reach'] >= 300, $p1['total']], [$all, 5000, true, $all]); $is('04 the next page continues without repeats', [array_intersect($ids($p1), $ids($p2)), $ids($p1)[0] > $ids($p2)[0], count($ids($p2)) > 0], [[], true, true]);
$db->exec("INSERT INTO crm_companies (workspace_id, ext_id, name, source) VALUES ($wid, 'name:zznew', 'ZZ New one', 'manual')"); $is('04 a company added meanwhile does not shift the pages', $ids($rows(['off' => count($ids($p1)), 'max' => $p1['max']])), $ids($p2));
foreach (['مؤسسه الاقدم', 'الاقدم الرياض', 'zzoldest.com', 'السعودية الأقدم', 'OLDEST'] as $q) $is("06 the oldest company is found by $q", $ids($rows(['q' => $q])), [$old]);
$is('06 filters and sorting cover every company', [$ids($rows(['ind' => 'construction'])), $rows(['stat' => 'ai'])['total'], array_slice($ids($rows(['sort' => 'emp', 'dir' => -1])), 0, 1) === $ids($rows(['q' => 'zzbig4999.com'])), $rows(['q' => 'nothing-here-zz'])['total']], [[$old], 5000, true, 0]);
$is('06 single rows and odd input', [$ids($rows(['ids' => "$old,0,x"])), $rows(['q' => ['a'], 'sort' => 'zz', 'off' => -5])['ok'] ?? null], [[$old], true]); $is('09 the list request hides the teammate contact too', strpos((string)($rows(['q' => 'zzb.com'], $ej)['html'] ?? ''), '987,654') === false, true);
echo $bad ? "targets: $bad failed of $n\n" : "OK target companies: $n checks\n"; exit($bad ? 1 : 0);
