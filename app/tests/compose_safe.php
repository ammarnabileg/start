<?php
// صفحة الإنشاء والمنشورات: المواعيد الإضافية تُستكمل بلا تكرار، والأخطاء بلغة المستخدم، والحذف يكمل من حيث وقف
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php'; foreach (glob(__DIR__ . '/../modules/*.php') as $f) require $f;
$bad = 0; $n = 0; $is = function (string $w, $a, $b) use (&$bad, &$n) { $n++; if ($a !== $b) { $bad++; echo "FAIL $w: ", json_encode($a, JSON_UNESCAPED_UNICODE), ' wanted ', json_encode($b, JSON_UNESCAPED_UNICODE), "\n"; } };
$ctl = function (array $x = []) { return json_decode((string)file_get_contents(getenv('ZERNIO_BASE') . '/ctl', false, stream_context_create(['http' => ['method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => json_encode($x ?: new stdClass)]])), true); };
$db = db(); $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Queue', ?, ?, 'user')")->execute(['queue' . getmypid() . '@test.invalid', password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId();
$db->exec("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Queue', $uid, 'approved', 'active', NOW())"); $wid = (int)$db->lastInsertId(); $db->exec("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES ($wid, $uid, 'owner', 'active')");
save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']); $GLOBALS['__ws_override'] = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch();
$z = ZernioMulti::forWorkspace($wid); $pid = (string)zernio_profile(); $fz = function () use ($z) { $z->freshen(); };
$iso = function (int $t) { return gmdate('Y-m-d\TH:i:s.000\Z', $t); }; $t0 = time() + 86400; $ps = [];
$mk = function (string $id, int $t, string $q = '', string $tx = '') use (&$ps, $iso, $pid) { $ps[$id] = ['_id' => $id, '_key' => 'k1', 'profileId' => $pid, 'status' => 'scheduled', 'content' => $tx ?: $id, 'scheduledFor' => $iso($t), 'platforms' => [['platform' => 'facebook', 'accountId' => 'acc_fb1']]] + ($q ? ['queuedFromProfile' => $pid, 'queueId' => $q] : []); };
$qs = ['queue1' => ['_id' => 'queue1', 'name' => 'Q1', 'slots' => [['dayOfWeek' => 1, 'time' => '10:00']], 'active' => true, 'timezone' => 'UTC', 'isDefault' => true], 'queue2' => ['_id' => 'queue2', 'name' => 'Q2', 'slots' => [['dayOfWeek' => 1, 'time' => '09:00']], 'active' => true, 'timezone' => 'UTC']];
$set = function (array $x = []) use ($ctl, &$ps, $qs, $fz) { $ctl($x + ['posts' => $ps, 'queues' => $qs, 'pg' => 1, 'busy' => 0, 'qstuck' => 0, 'fail' => [], 'seen' => [], 'log' => []]); $fz(); };
$_COOKIE['lang'] = 'ar'; $set();
// 69
$u = function (string $m) { return pub_err_text($m); }; $ar = function (string $m) { return (bool)preg_match('/\p{Arabic}/u', $m) && !preg_match('/[a-z]{5,}/', $m); };
foreach (['Duplicate content is not allowed', 'Access token has expired', 'Rate limit exceeded', 'Caption exceeds maximum of 2200 characters', 'Video file is too large', 'Something odd happened', 'خطأ من Zernio (422): weird thing'] as $m) $is("arabic: $m", $ar($u($m)), true);
$is('length is kept', strpos($u('Text exceeds 280 characters'), '280') !== false, true); $is('our own text is untouched', $u('حدث خطأ'), 'حدث خطأ'); $is('unknown differs from a duplicate', $u('Something odd happened') !== $u('Duplicate content'), true);
// 74: خطة محفوظة تُستكمل
$dt = function (int $d) { return date('Y-m-d\T10:00:00', time() + $d * 86400); }; $pl = ['content' => 'xr', 'timezone' => 'UTC', 'platforms' => [['platform' => 'facebook', 'accountId' => 'acc_fb1']]];
$cnt = function () use ($ctl) { return count(array_filter($ctl()['posts'], function ($p) { return $p['content'] === 'xr'; })); };
cp_xrun_start('a1', $pl, [$dt(3), $dt(4), $dt(5), $dt(6)]); cp_xrun_go($z, 0); $is('saved before any work', [$cnt(), cp_xrun_get()['n'], cp_xrun_stalled()], [0, 4, false]);
cp_xrun_go($z); $x = cp_xrun_get(); $is('creates every date', [$cnt(), $x['ok'], $x['end'], $x['pl']], [4, 4, 1, []]); cp_xrun_go($z); $is('a finished plan does nothing', $cnt(), 4);
$set(); cp_xrun_start('a2', $pl, [$dt(3), $dt(4)]); ps_create($z, ['scheduledFor' => $dt(3)] + $pl); $x = cp_xrun_get(); $x['cur'] = 0; $x['at'] = time() - 200; mi_cache_put(cp_xrun_key(), $x); $is('a dead run is seen', cp_xrun_stalled(), true); cp_xrun_go($z); $is('resume does not repeat the post in hand', [$cnt(), cp_xrun_get()['ok']], [2, 2]);
$set(['fail' => ['422']]); cp_xrun_start('a3', $pl, [$dt(3), $dt(4)]); cp_xrun_go($z); $x = cp_xrun_get(); $is('a refused date is named and the rest continue', [$x['ok'], count($x['bad']), $ar($x['bad'][0])], [1, 1, true]);
// 78
$d = UPLOADS_DIR . '/cache'; @mkdir($d, 0775, true); touch("$d/chunk_1_old_0.part", time() - 9000); touch("$d/chunk_1_new_0.part"); cp_chunks_gc(); clearstatcache(); $is('only old chunks go', [is_file("$d/chunk_1_old_0.part"), is_file("$d/chunk_1_new_0.part")], [false, true]); unlink("$d/chunk_1_new_0.part");
// المتصفح
$jar = tempnam(sys_get_temp_dir(), 'cj'); $web = function (string $q, $post = null) use ($jar) { $c = curl_init(getenv('TEST_BASE') . '/index.php?' . $q); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => 1, CURLOPT_TIMEOUT => 90] + ($post !== null ? [CURLOPT_POSTFIELDS => http_build_query($post)] : [])); $r = (string)curl_exec($c); curl_close($c); return $r; };
$tok = function (string $h) { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; }; $web('p=login', ['_csrf' => $tok($web('p=login')), 'email' => 'queue' . getmypid() . '@test.invalid', 'password' => 'Safe-pass-1']); $web('p=pref&lang=ar'); $t = $tok($web('p=compose'));
$is('signed in', $t !== '', true);
// 80: صفحات المقفل لا تُقرأ كل مرة
$ps = []; for ($i = 0; $i < 290; $i++) $mk(sprintf('pp%04d', $i), $t0 + $i * 60); $skip = array_map(function ($i) { return sprintf('pp%04d', $i); }, range(0, 219));
$ps = array_reverse($ps, true); $set(); $pg = 1; $base = 0; $del = 0; $calls = 0; $lk = 0;
do { $r = json_decode($web('p=posts', ['_csrf' => $t, 'action' => 'purge_scheduled', 'pg' => $pg, 'skip' => $skip]), true); $calls++; if (empty($r['ok'])) { var_dump($r); break; } $del += $r['deleted']; $lk = $base + $r['locked']; $pg = $r['pg']; $base += $r['lk']; } while ($r['more'] && $calls < 20);
$left = count($ctl()['posts']); $is('bulk delete ends with the right counts', [$del + $left, $r['more'], $lk], [290, false, 0]); $is('starts at the first page with work', [$del, $left, $calls, $pg], [70, 220, 2, 3]); $sn = array_slice($ctl()['seen'], -1);
// 81
$ps = []; $mk('pd1', $t0); $set(); ps_lock('post:pd1'); $r = json_decode($web('p=posts', ['_csrf' => $t, 'action' => 'delete_json', 'ids' => ['pd1']]), true); $is('a busy post is not deleted', [$r['ok'], isset($ctl()['posts']['pd1'])], [[], true]); ps_unlock('post:pd1'); $r = json_decode($web('p=posts', ['_csrf' => $t, 'action' => 'delete_json', 'ids' => ['pd1']]), true); $is('then it is', $r['ok'], ['pd1']);
// 75
$mk('pe1', $t0); $set(['gone' => 503]); $h = $web('p=compose&edit=pe1'); $is('an outage is not "cannot edit"', [strpos($h, 'عطل مؤقت') !== false, strpos($h, 'يمكن تعديل المنشورات المجدولة') !== false], [true, false]);
$h = $web('p=compose&edit=pe1', ['_csrf' => $t, 'edit_id' => 'pe1', 'content' => 'KEEPME text', 'mode' => 'schedule', 'when' => date('Y-m-d\TH:i', time() + 90000), 'accounts' => ['acc_fb1']]); $is('the typed edit stays', [strpos($h, 'KEEPME text') !== false, strpos($h, 'فلم نحفظ تعديلك') !== false], [true, true]); $ctl(['gone' => 0]);
// 78: تجميع القطع سليم ولا يبقى منها شيء
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='); $r = null;
foreach ([substr($png, 0, 30), substr($png, 30)] as $i => $bit) { $tf = tempnam(sys_get_temp_dir(), 'ck'); file_put_contents($tf, $bit); $c = curl_init(getenv('TEST_BASE') . '/index.php?p=compose'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_COOKIEFILE => $jar, CURLOPT_POSTFIELDS => ['_csrf' => $t, 'action' => 'chunk', 'uploadId' => 'abcdefgh12', 'index' => $i, 'total' => 2, 'filename' => 'a.png', 'mime' => 'image/png', 'chunk' => new CURLFile($tf)]]); $r = json_decode((string)curl_exec($c), true); unlink($tf); }
$is('chunks are joined, sent and removed', [$r['ok'] ?? $r, $r['done'] ?? null, glob("$d/chunk_*")], [true, true, []]);
// 76 و77 و82
$r = json_decode($web('p=compose&ajax=queue'), true); $is('next free slot', $r['ok'] ?? null, true); $r = json_decode($web('p=compose&ajax=best&acc[]=acc_fb1&acc[]=acc_ig1'), true); $is('best times', $r['ok'] ?? null, true);
$k = "ps_metrics_$wid"; $web('p=posts'); $is('metrics kept for the company', is_array(mi_cache_get($k, 1800)), true);
// 54 و55: المخزون بصفحات والبحث فيه كله
$db->exec("INSERT INTO cp_plans (workspace_id, user_id, name, goal, cnt, opts, refs, stage, status) VALUES ($wid, $uid, 'P', 'g', 5, '{}', '[]', 'done', 'review')"); $pl0 = (int)$db->lastInsertId(); $q = $db->prepare("INSERT INTO cp_items (plan_id, workspace_id, seq, topic, linkedin, x, headline, status) VALUES ($pl0, $wid, ?, ?, ?, 'x', 'h', 'approved')");
$db->beginTransaction(); for ($i = 1; $i <= 400; $i++) $q->execute([$i, json_encode(['title' => "T$i"]), $i === 390 ? 'needle نص' : "text $i"]); $db->commit();
$bl = function (array $x) use ($web, $t) { return json_decode($web('p=compose', ['_csrf' => $t, 'action' => 'bank_list'] + $x), true); }; $a1 = $bl([]); $a2 = $bl(['off' => $a1['next']]); $is('pages', [count($a1['items']), $a1['total'], $a1['next'], count(array_intersect(array_column($a1['items'], 'id'), array_column($a2['items'], 'id')))], [30, 400, 30, 0]);
$a3 = $bl(['q' => 'needle']); $is('search covers all', [count($a3['items']), $a3['items'][0]['title'] ?? '', $a3['next']], [1, 'T390', 0]); $a4 = $bl(['q' => 'zzz']); $is('nothing found is not an empty bank', [$a4['total'], $a4['all']], [0, 400]);
// 57
$one = (int)$a1['items'][0]['id']; foreach ([substr($png, 0, 30), substr($png, 30)] as $i => $bit) { $tf = tempnam(sys_get_temp_dir(), 'ck'); file_put_contents($tf, $bit); $c = curl_init(getenv('TEST_BASE') . '/index.php?p=content_bank'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_COOKIEFILE => $jar, CURLOPT_POSTFIELDS => ['_csrf' => $t, 'action' => 'media', 'id' => $one, 'uploadId' => 'bcdefgh123', 'index' => $i, 'total' => 2, 'filename' => 'a.png', 'chunk' => new CURLFile($tf)]]); $raw = (string)curl_exec($c); $r = json_decode($raw, true); unlink($tf); }
$is('a large file reaches the bank in pieces', [$r['ok'] ?? $raw, count($r['media'] ?? []), glob("$d/chunk_*")], [true, 1, []]);
@unlink($jar); echo $bad ? "$bad failed of $n\n" : "compose: all $n passed\n"; exit($bad ? 1 : 0);
