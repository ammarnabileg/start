<?php
// خطة المحتوى ومخزونه، وتخصيص الرئيسية، والجرس. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require $f;
$base = getenv('TEST_BASE2'); $mock = getenv('ZERNIO_BASE'); $bad = 0; $n = 0; $jar = tempnam(sys_get_temp_dir(), 'jar');
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$ctl = function (array $a = []) use ($mock) { $c = curl_init($mock . '/ctl'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($a ?: new stdClass())]); return json_decode((string)curl_exec($c), true); };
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
$t = $csrf($web('p=content_plan')); $is('page opens', $t !== '', true);
$do = function (string $p, array $a) use ($web, &$t) { $r = $web('p=' . $p, $a + ['_csrf' => $t]); $i = strpos($r, '{'); return $i === false ? [] : (json_decode(substr($r, $i), true) ?: []); };
$plan = function (string $st, string $sg, int $cnt = 5, ?int $u = null) use ($db, $wid, $uid) { $db->prepare('INSERT INTO cp_plans (workspace_id, user_id, name, goal, cnt, opts, refs, stage, status) VALUES (?, ?, ?, "g", ?, "{}", "[]", ?, ?)')->execute([$wid, $u ?? $uid, 'P' . uniqid(), $cnt, $sg, $st]); return (int)$db->lastInsertId(); };
$item = function (int $p, int $seq, string $st = 'pending', ?string $li = null, ?string $post = null) use ($db, $wid) { $db->prepare('INSERT INTO cp_items (plan_id, workspace_id, seq, topic, linkedin, x, status, post_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$p, $wid, $seq, json_encode(['title' => 'T' . $seq]), $li, $li, $st, $post]); return (int)$db->lastInsertId(); };
$one = function (string $q) use ($db) { return $db->query($q)->fetch(PDO::FETCH_NUM); };
$media = function (string $mime, bool $gone = false) use ($db, $wid) { $c = array_column($db->query('SHOW COLUMNS FROM media_files')->fetchAll(), 'Field'); $v = array_intersect_key(['workspace_id' => $wid, 'name' => 'f', 'path' => 'x', 'file' => 'x', 'size' => 1, 'mime' => $mime, 'deleted_at' => $gone ? gmdate('Y-m-d H:i:s') : null], array_flip($c)); $db->prepare('INSERT INTO media_files (' . implode(',', array_keys($v)) . ') VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')')->execute(array_values($v)); return (int)$db->lastInsertId(); };
// content_plan-05: القائمة لا تحمّل مستندات التصميم
$p = $plan('review', 'posts', 30); $big = json_encode(['v' => str_repeat('x', 1500000)]); for ($i = 1; $i <= 30; $i++) $item($p, $i, 'draft', "نص $i");
$db->prepare('UPDATE cp_items SET design_doc = ?, design_doc_hist = ? WHERE plan_id = ? AND seq <= 20')->execute([$big, json_encode([$big, 'b']), $p]); $db->exec("UPDATE cp_items SET design_doc_hist = 'broken' WHERE plan_id = $p AND seq = 20"); $m0 = memory_get_usage(); memory_reset_peak_usage(); $its = cpl_items($p);
$is('design flag and versions without the documents', [count($its), $its[0]['has_doc'], $its[0]['n_vers'], $its[19]['n_vers'], $its[25]['has_doc'], isset($its[0]['design_doc']), cpl_item($its[0]['id'])['n_vers']], [30, 1, 2, 0, 0, false, 2]); $is('memory stays small', memory_get_peak_usage() - $m0 < 8 * 1048576, true); $db->exec("DELETE FROM cp_items WHERE plan_id = $p"); $db->exec("DELETE FROM cp_plans WHERE id = $p");
// content_plan-08: البحث يصل إلى كل الخطط
for ($i = 1; $i <= 45; $i++) $db->prepare('UPDATE cp_plans SET name = ? WHERE id = ?')->execute(["خطة بحث $i%", $plan('done', 'posts')]);
$fp = function (string $q) use ($web) { $r = $web('p=content_plan&ajax=plans&' . $q); return json_decode(substr($r, (int)strpos($r, '{')), true) ?: []; };
[$x, $c] = cpl_plans_find('خطة بحث 2%'); $is('percent sign is literal', [$c, $x[0]['name'] ?? ''], [1, 'خطة بحث 2%']); [$x, $c] = cpl_plans_find('خطة بحث', 30); $is('second page', [count($x), $c], [15, 45]);
$db->exec("DELETE FROM cp_plans WHERE workspace_id = $wid AND name LIKE 'خطة بحث%'");
// content_bank-02: الصفحة تفتح بأول 30 والبقية من الخادم
$p = $plan('review', 'done', 400); $p2 = $plan('review', 'done', 3); $db->beginTransaction(); for ($i = 1; $i <= 400; $i++) $item($p, $i, 'approved', $i === 377 ? 'كلمةنادرة 50%' : "نص $i"); $db->commit(); $db->exec("UPDATE cp_items SET linkedin = CONCAT(linkedin, REPEAT(' كلمة', 300)), image_prompt = REPEAT('prompt ', 200) WHERE plan_id = $p"); $z1 = $item($p2, 1, 'approved', 'مشروع آخر');
$db->exec("UPDATE cp_items SET headline = 'عنوان واحد' WHERE plan_id = $p AND seq IN (5, 390)"); $db->exec("UPDATE cp_items SET carousel = '[{\"role\":\"a\",\"title\":\"b\",\"body\":\"c\"}]' WHERE plan_id = $p AND seq = 9");
$h = $web('p=content_bank'); $is('light page', strlen($h) < 400000, true); $bl = function (string $q) use ($web) { $r = $web('p=content_bank&ajax=list&' . $q); return json_decode(substr($r, (int)strpos($r, '{')), true) ?: []; };
$x = $bl('off=390'); $is('last page', [count($x['items'] ?? []), $x['total'] ?? null, $x['n'] ?? null], [11, 401, 401]); $x = $bl('q=' . urlencode('كلمةنادرة 50%')); $is('search reaches every post', [count($x['items'] ?? []), $x['items'][0]['seq'] ?? null, $x['n'] ?? null], [1, 377, 401]);
$x = $bl("plan=$p2"); $is('by plan', array_column($x['items'] ?? [], 'id'), [$z1]); $is('by type', [$bl('ty=car')['total'] ?? null, $bl('ty=noimg')['total'] ?? null, $bl('ty=img')['total'] ?? null], [1, 401, 0]); $is('repeat is found across pages', strpos(implode(' ', cpl_bank(['plan' => $p], 389, 1)['items'][0]['qc'] ?? []), '5') !== false, true);
// content_bank-08 إلى 13 و17 و21 و23
$sp = function (array $x) use ($do, $z1) { return $do('content_bank', $x + ['action' => 'spread', 'ids' => json_encode([$z1, 1, 2]), 'start' => date('Y-m-d', time() + 5 * 86400) . 'T21:00', 'every' => 3]); };
$is('hours out of range', [$sp(['from' => 50, 'to' => 99])['ok'] ?? null, $sp(['from' => -5, 'to' => 9])['ok'] ?? null, $sp(['from' => 9, 'to' => 9])['ok'] ?? null], [false, false, false]);
$is('window over midnight', array_map(function ($x) { return substr($x, 11, 5); }, $sp(['from' => 20, 'to' => 2])['times'] ?? []), ['21:00', '00:00', '20:00']); $is('past one year', $sp(['from' => 9, 'to' => 21, 'every' => 24, 'start' => '2099-01-01T10:00'])['ok'] ?? null, false);
$c9 = (int)$one("SELECT id FROM cp_items WHERE plan_id = $p AND seq = 9")[0]; $is('slides are checked', [$do('content_bank', ['action' => 'edit', 'id' => $c9, 'carousel' => '[{"title":"","body":"x"}]'])['ok'] ?? null, $do('content_bank', ['action' => 'edit', 'id' => $c9, 'carousel' => '[]'])['ok'] ?? null, $do('content_bank', ['action' => 'edit', 'id' => $c9, 'carousel' => '[{"title":"new","body":"c"}]'])['ok'] ?? null], [false, false, true]);
$is('unknown file is not removed', $do('content_bank', ['action' => 'media', 'id' => $c9, 'remove' => 999999])['ok'] ?? null, false);
$db->exec("UPDATE cp_items SET pub_error = 'x', updated_at = '2020-01-01 00:00:00' WHERE id = $c9"); $x = $bl('ty=err'); $is('failed filter', [array_column($x['items'] ?? [], 'id'), $x['bad'] ?? null], [[$c9], 1]); $is('oldest first', $bl('so=old')['items'][0]['id'] ?? null, $c9);
$ids = array_map('intval', $db->query("SELECT id FROM cp_items WHERE plan_id = $p ORDER BY id LIMIT 60")->fetchAll(PDO::FETCH_COLUMN)); $x = $do('content_bank', ['action' => 'back', 'ids' => json_encode($ids)]); $is('sixty go back', [$x['n'] ?? null, (int)$one("SELECT COUNT(*) FROM cp_items WHERE plan_id = $p AND status = 'draft'")[0], $do('content_bank', ['action' => 'back', 'ids' => json_encode($ids)])['n'] ?? null], [60, 60, 0]);
$db->exec("DELETE FROM cp_items WHERE plan_id IN ($p, $p2)"); $db->exec("DELETE FROM cp_plans WHERE id IN ($p, $p2)");
// content_plan-03
$p = $plan('generating', 'outline'); $r = $do('content_plan&plan=' . $p, ['action' => 'stop']); $is('early stop keeps the step', [$r['status'] ?? null, $r['stage'] ?? null], ['paused', 'outline']);
$r = $do('content_plan&plan=' . $p, ['action' => 'resume']); $is('resume goes on', [$r['status'] ?? null, $r['stage'] ?? null], ['generating', 'outline']);
$p = $plan('review', 'done'); $r = $do('content_plan&plan=' . $p, ['action' => 'resume']); $is('old empty plan resumes', [$r['status'] ?? null, $r['stage'] ?? null], ['generating', 'outline']);
$p = $plan('generating', 'posts'); $item($p, 1, 'draft', 'text'); $r = $do('content_plan&plan=' . $p, ['action' => 'stop']); $is('late stop goes to review', $r['status'] ?? null, 'review');
// content_plan-06
$k = "SELECT value FROM settings WHERE name = 'cpl_wiz_{$wid}_{$uid}'"; $do('content_plan', ['action' => 'wizdraft', 'data' => '{"goal":"keep"}']);
$is('big draft refused', $do('content_plan', ['action' => 'wizdraft', 'data' => json_encode(['goal' => str_repeat('a', 31000)])])['ok'] ?? null, false); $is('bad draft refused', $do('content_plan', ['action' => 'wizdraft', 'data' => '{bad'])['ok'] ?? null, false);
$is('old draft stays', json_decode((string)($one($k)[0] ?? ''), true)['goal'] ?? null, 'keep');
// content_plan-09
$p = $plan('topics', 'posts', 2); $a = $item($p, 1); $item($p, 2); $r = $do('content_plan&plan=' . $p, ['action' => 'deltopic', 'id' => $a]); $is('idea deleted', $r['count'] ?? null, 1);
$r = $do('content_plan&plan=' . $p, ['action' => 'undeltopic', 'id' => $a]); $is('idea is back', [$r['count'] ?? null, $one("SELECT seq, status FROM cp_items WHERE id = $a")], [2, [1, 'pending']]); $is('undo once', $do('content_plan&plan=' . $p, ['action' => 'undeltopic', 'id' => $a])['ok'] ?? null, false);
// content_plan-10
$p = $plan('review', 'done', 3); $item($p, 1, 'draft', 'x'); $item($p, 2, 'approved', 'x'); $item($p, 3, 'scheduled', 'x', 'zz1'); $r = $do('content_plan&plan=' . $p, ['action' => 'delete']);
$is('mixed plan', [$r['n'] ?? null, $r['left'] ?? null, strpos($r['msg'] ?? '', 'بقيت الخطة') !== false, $one("SELECT cnt, status FROM cp_plans WHERE id = $p")], [2, 1, true, [1, 'done']]);
$p = $plan('review', 'done', 1); $item($p, 1, 'draft', 'x'); $r = $do('content_plan&plan=' . $p, ['action' => 'delete']); $is('plain plan goes', [$r['left'] ?? null, $one("SELECT COUNT(*) FROM cp_plans WHERE id = $p")[0]], [0, 0]);
// content_plan-17 و21
$n0 = $one("SELECT COUNT(*) FROM cp_plans WHERE workspace_id = $wid")[0]; foreach ([0, -3, '', '2.5', ['a'], 'x'] as $c) $is('count ' . json_encode($c), $do('content_plan', ['action' => 'create', 'data' => json_encode(['goal' => 'g', 'count' => $c])])['ok'] ?? null, false);
$is('array goal', $do('content_plan', ['action' => 'create', 'data' => json_encode(['goal' => ['a'], 'count' => 2])])['ok'] ?? null, false); $is('no plan was made', $one("SELECT COUNT(*) FROM cp_plans WHERE workspace_id = $wid")[0], $n0);
$is('good count', $do('content_plan', ['action' => 'create', 'data' => json_encode(['goal' => 'fine', 'count' => '3'])])['ok'] ?? null, true);
$p = $plan('review', 'done', 1); $a = $item($p, 1, 'draft', 'body'); $sv = function ($f) use ($do, $p, $a) { return $do('content_plan&plan=' . $p, ['action' => 'save', 'id' => $a, 'f' => is_string($f) ? $f : json_encode($f)])['ok'] ?? null; };
$is('array text', $sv(['x' => ['a']]), false); $is('array slide', $sv(['carousel' => [['title' => ['a']]]]), false); $is('unknown field', $sv(['xx' => 'a']), false); $is('bad json', $sv('{bad'), false); $is('nothing changed', $one("SELECT linkedin, x FROM cp_items WHERE id = $a"), ['body', 'body']); $is('good save', $sv(['x' => 'short']), true);
$b = $item($p, 2, 'approved', 'bank'); $is('array in the bank', $do('content_bank', ['action' => 'edit', 'id' => $b, 'x' => ['a']])['ok'] ?? null, false); $is('bank text stays', $one("SELECT x FROM cp_items WHERE id = $b")[0], 'bank');
// content_plan-19
$im = $media('image/png'); $rf = function (array $r) use ($do, $p, $a) { return $do('content_plan&plan=' . $p, ['action' => 'itemrefs', 'id' => $a, 'refs' => json_encode(['refs' => $r])])['ok'] ?? null; };
$is('image', $rf([$im]), true); $is('deleted file', $rf([$im, $media('image/png', true)]), false); $is('not an image', $rf([$media('application/pdf')]), false); $is('refs stay', json_decode((string)$one("SELECT refs FROM cp_items WHERE id = $a")[0], true)['refs'], [$im]);
$db->exec("UPDATE media_files SET deleted_at = NOW() WHERE id = $im"); $im2 = $media('image/png'); $is('deleted later drops out', [$rf([$im, $im2]), json_decode((string)$one("SELECT refs FROM cp_items WHERE id = $a")[0], true)['refs']], [true, [$im2]]);
// content_plan-27: ملف نُزّل ثم عُدّل المنشور في الموقع
$p = $plan('review', 'done', 2); $a = $item($p, 1, 'draft', 'one'); $b = $item($p, 2, 'draft', 'two'); $f = tempnam(sys_get_temp_dir(), 'x');
$file = function (array $chg) use ($p, $f) { static $base = null; $base = $base ?? cpl_items($p); $its = array_map(function ($i) use ($chg) { return ($chg[$i['id']] ?? []) + $i; }, $base); file_put_contents($f, cpl_export_xlsx(cpl_plan($p), $its)); return cpl_import_xlsx($p, $f); };
$file([]); cpl_save_item($a, ['linkedin' => 'site edit']); $r = $file([$a => ['linkedin' => 'file a'], $b => ['linkedin' => 'file b']]); $is('newer edit is kept', [$r[0], $r[4], $one("SELECT linkedin FROM cp_items WHERE id = $a")[0], $one("SELECT linkedin FROM cp_items WHERE id = $b")[0]], [1, [1], 'site edit', 'file b']);
$is('old text can be restored', json_decode((string)setting('cpl_prev_' . $b), true)['linkedin'] ?? null, 'two'); $r = $file([$b => ['linkedin' => 'file b2']]); $is('same file twice', [$r[0], $one("SELECT linkedin FROM cp_items WHERE id = $b")[0]], [1, 'file b2']); @unlink($f);
// content_bank-03 و07
$ctl(['wa' => 1, 'fail' => []]); $p = $plan('review', 'done', 6); $a = $item($p, 1, 'approved', 'bank one'); $pub = function (int $id, array $ac) use ($do) { return $do('content_bank', ['action' => 'publish', 'type' => 'now', 'ids' => "[$id]", 'accounts' => json_encode($ac)]); };
$acc = function () use ($one, $wid, $uid) { return json_decode((string)($one("SELECT value FROM settings WHERE name = 'cb_accounts_{$wid}_{$uid}'")[0] ?? 'null'), true); }; $h = $web('p=content_bank&fresh=1'); $is('messaging account is not offered', [strpos($h, 'acc_fb1') !== false, strpos($h, 'acc_wa1') !== false], [true, false]);
$is('publish', $pub($a, ['acc_fb1', 'ZZZ'])['results'][0]['ok'] ?? null, true); $is('only real accounts are kept', $acc(), ['acc_fb1']); $a = $item($p, 2, 'approved', 'bank two');
$is('empty choice', $pub($a, [])['ok'] ?? null, false); $is('made up account', $pub($a, ['ZZZ'])['ok'] ?? null, false); $r = $pub($a, ['acc_wa1']); $is('messaging account refused', [$r['results'][0]['ok'] ?? null, $one("SELECT status FROM cp_items WHERE id = $a")[0], $acc()], [false, 'approved', ['acc_fb1']]);
// content_bank-01 و05
$mk = function (string $id, string $st, array $pl = []) { return [$id => ['_id' => $id, '_key' => 'k1', 'profileId' => 'prof1', 'content' => $id, 'status' => $st, 'platforms' => $pl]]; }; $fail = [['platform' => 'facebook', 'status' => 'published'], ['platform' => 'instagram', 'status' => 'failed', 'errorMessage' => 'no image']];
$ctl(['posts' => $ctl()['posts'] + $mk('syncpub', 'published') + $mk('syncpart', 'partial', $fail) + $mk('syncfail', 'failed', [$fail[1]]) + $mk('syncwait', 'scheduled')]); $db->exec("DELETE FROM cp_items WHERE post_id = 'zz1'");
$s = []; foreach (['syncpub', 'syncpart', 'syncfail', 'syncwait', 'syncgone'] as $i => $x) $s[$x] = $item($p, 10 + $i, 'scheduled', $x, $x); $log0 = $ctl()['log']; $r = $do('content_bank', ['action' => 'sync']); $is('changes counted', $r['n'] ?? null, 4);
$g = function (string $x) use ($one, $s) { return $one("SELECT status, pub_error IS NOT NULL FROM cp_items WHERE id = {$s[$x]}"); }; foreach (['syncpub' => ['published', 0], 'syncpart' => ['published', 1], 'syncfail' => ['approved', 1], 'syncwait' => ['scheduled', 0], 'syncgone' => ['draft', 0]] as $x => $w1) $is($x, $g($x), $w1);
$is('nothing was sent to the service', $ctl()['log'], $log0); $is('not again at once', $do('content_bank', ['action' => 'sync'])['n'] ?? null, 0);
$h = $web('p=content_bank'); $is('reason stays on the page', [strpos($h, 'id="cb-rv"') !== false, strpos($h, 'no image') !== false], [true, true]); $do('content_bank', ['action' => 'clrerr', 'id' => $s['syncpart']]); $is('reviewed leaves the list', strpos($web('p=content_bank'), 'id="cb-rv"'), false);
$ctl(['posts' => $mk('syncfail', 'published') + $ctl()['posts']]); $n0 = count($ctl()['posts']); $r = $pub($s['syncfail'], ['acc_fb1']); $is('already resent elsewhere', [$r['results'][0]['ok'] ?? null, $g('syncfail')[0], count($ctl()['posts'])], [false, 'published', $n0]);
$db->exec("DELETE FROM settings WHERE name = 'cb_sync_$wid'"); $db->exec("DELETE FROM cp_items WHERE id = {$s['syncwait']}"); $a = $item($p, 20, 'scheduled', 'q', 'unknown1'); $do('content_bank', ['action' => 'sync']); $is('all unknown: nothing is touched', $one("SELECT status FROM cp_items WHERE id = $a")[0], 'scheduled');
// dashboard-02
$lay = function () use ($one, $wid, $uid) { return json_decode((string)($one("SELECT value FROM settings WHERE name = 'dash_lay_{$wid}_{$uid}'")[0] ?? ''), true); }; $do('dashboard&ajax=layout', ['lay' => '{"order":["ads","todo"],"hidden":["brief"]}']); $w1 = ['order' => ['ads', 'todo'], 'hidden' => ['brief']]; $is('layout saved', $lay(), $w1);
foreach (['xxx', '', '5', '[]', '{}'] as $x) $is("layout $x", $do('dashboard&ajax=layout', ['lay' => $x])['ok'] ?? null, false); $is('layout stays', $lay(), $w1); $is('reset', [$do('dashboard&ajax=layout', ['reset' => 1])['ok'] ?? null, $lay()], [true, null]);
// dashboard-06: خطأ الخدمة لا يظهر بنصه
$ctl(['ads400' => 1]); $h = $web('p=dashboard&ajax=ads'); $is('ads error in plain words', [strpos($h, 'تعذّر تحميل أرقام الإعلانات') !== false, stripos($h, 'zernio') !== false, strpos($h, 'boom') !== false], [true, false, false]); $ctl(['ads400' => 0]);
// dashboard-01: الصفحة تظهر قبل رد الخدمة، ثم تُملأ بطلب مستقل
$ctl(['ads400' => 0, 'accslow' => 2500]); $t0 = microtime(true); $h = $web('p=dashboard&refresh=1'); $is('dash-01 shown before the provider answers', [microtime(true) - $t0 < 2, strpos($h, 'ajax=fill') !== false], [true, true]);
$r = $web('p=dashboard&ajax=fill'); $is('dash-01 fill', json_decode($r, true)['ok'] ?? $r, true); $h = $web('p=dashboard'); $is('dash-01 then complete', [strpos($h, 'data-wait') === false, strpos($h, 'ajax=fill') === false, strpos($h, 'data-w="accounts"') !== false], [true, true, true]); $ctl(['accslow' => 0]);
// dashboard-03: كل صفحة في الخريطة موجودة، والصفحات الأساسية لها وكيل
$pm = ai_team_page_map(); $is('dash-03 agents', array_values(array_filter(['automations', 'leads', 'competitors', 'vendors', 'ad_report', 'gmb_reviews', 'ad_audiences', 'mail', 'media', 'knowledge', 'forms'], fn($x) => !isset($pm[$x]))), []); $is('dash-03 known agents', array_diff($pm, ai_team_keys()), []);
$is('dash-05 light image', filesize(__DIR__ . '/../../assets/workspace_signal.webp') < 256000 && strpos((string)file_get_contents(__DIR__ . '/../../assets/ai_team_scene.html'), 'workspace_signal.png') === false, true);
// dashboard-13 و15 و37 و11 و31
$is('dash-13 bank to publishing', array_map('ai_team_agent', ['content_bank.now', 'content_bank.queue', 'content_bank.schedule', 'content_bank.edit', 'content_plan.import', 'post.create', 'x.y']), ['publishing', 'publishing', 'publishing', 'content', 'content', 'content', null]);
$sg = fn(string $k) => substr(hash_hmac('sha256', "todo|$wid|$uid|$k", thumb_key()), 0, 20); $hd = fn() => array_keys((array)json_decode((string)($one("SELECT value FROM settings WHERE name = 'home_done_{$wid}_{$uid}'")[0] ?? ''), true));
foreach ([['zz:1', ''], ['zz:1', 'x'], ['', ''], ['', $sg('')], ['tk:1:1', $sg('tk:1:2')]] as [$tk, $ts]) { $r = $do('dashboard&ajax=todo', ['k' => $tk, 's' => $ts, 'act' => 'done']); $is("dash-15 invented $tk", [$r['ok'] ?? null, !empty($r['error'])], [false, true]); }
$is('dash-15 nothing saved', $hd(), []); $is('dash-15 shown item', [$do('dashboard&ajax=todo', ['k' => 'tk:1:1', 's' => $sg('tk:1:1'), 'act' => 'done'])['ok'] ?? null, $hd()], [true, ['tk:1:1']]);
$is('dash-15 undo', [$do('dashboard&ajax=todo', ['k' => 'tk:1:1', 's' => $sg('tk:1:1'), 'act' => 'undo'])['ok'] ?? null, $hd()], [true, []]);
@unlink(ai_team_seen_file($wid)); ai_team_mark($wid, 'ads'); ai_team_mark($wid, 'crm'); ai_team_mark($wid, 'nope'); $is('dash-31 both kept', array_keys((array)json_decode((string)file_get_contents(ai_team_seen_file($wid)), true)), ['ads', 'crm']);
$is('dash-11 shared state', array_intersect_key((array)json_decode($web('p=dashboard&ajax=aiteam'), true), ['ads' => 1, 'crm' => 1, 'tenders' => 1]), ['ads' => 1, 'tenders' => 0, 'crm' => 1]);
// dashboard-04
$db->exec("DELETE FROM crm_notifs WHERE workspace_id = $wid"); for ($i = 1; $i <= 30; $i++) $db->prepare("INSERT INTO crm_notifs (workspace_id, user_id, kind, body) VALUES (?, ?, 'team', ?)")->execute([$wid, $uid, 'note ' . max(3, $i)]); // أول ثلاثة متطابقة
$un = function () use ($one, $wid) { return $one("SELECT COUNT(*) FROM crm_notifs WHERE workspace_id = $wid AND seen = 0")[0]; }; $f = json_decode($web('p=alerts&feed=1'), true)['items'] ?? []; $ids = array_values(array_filter(array_column($f, 'id'))); $is('bell shows a part', count($ids) > 0 && count($ids) < 28, true);
$do('alerts', ['action' => 'seen_ids', 'ids' => json_encode($ids)]); $is('only the shown are read', $un(), 30 - count($ids)); $l = $one("SELECT MAX(id) FROM crm_notifs WHERE workspace_id = $wid AND body = 'note 3'")[0]; $do('alerts', ['action' => 'seen_ids', 'ids' => json_encode(['c' . $l])]); $is('copies are read together', $un(), 30 - count($ids) - 3);
$do('alerts', ['action' => 'all_seen']); $is('all read', $un(), 0);
// content_plan-15 إلى 56
$code = function (string $q, ?array $post = null) use ($base, $jar, &$t) { $c = curl_init($base . '/index.php?' . $q); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 30] + ($post === null ? [] : [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post + ['_csrf' => $t])])); curl_exec($c); return (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); };
$is('missing plan', [$code('p=content_plan&plan=99999999'), $code('p=content_plan&plan=99999999&export=csv')], [404, 404]); $is('missing plan says so', strpos($web('p=content_plan&plan=99999999'), 'الخطة غير موجودة') !== false, true);
$p = $plan('review', 'done', 2); $a = $item($p, 1, 'draft', 'text one'); $b = $item($p, 2, 'approved', '=cmd()'); $u = 'content_plan&plan=' . $p; $is('unknown export', $code("p=$u&export=pdf"), 400);
$h = $web("p=$u&export=csv"); $is('csv in words', [strpos($h, 'الموضوع') !== false, strpos($h, 'مسودة') !== false, strpos($h, 'معتمد') !== false, strpos($h, 'draft') !== false, strpos($h, "'=cmd()") !== false], [true, true, true, false, true]);
$is('set checks', [$code("p=$u", ['action' => 'set', 'ids' => '[]', 'status' => 'approved']), $code("p=$u", ['action' => 'set', 'ids' => "[$a]", 'status' => 'zz']), $code("p=$u", ['action' => 'set', 'ids' => "[$a]", 'status' => 'approved'])], [422, 422, 200]);
$is('no media for a kind', [$code("p=$u", ['action' => 'usefmt', 'id' => $a, 'kind' => 'video']), $one("SELECT fmt FROM cp_items WHERE id = $a")[0] === 'video'], [409, false]); $is('pause with nothing running', $code("p=$u", ['action' => 'pause']), 409); $is('import without a file', $code("p=$u", ['action' => 'import']), 422);
$do($u, ['action' => 'rename', 'name' => 'New ' . $p]); $is('rename is logged', (int)$one("SELECT COUNT(*) FROM activity_log WHERE action = 'content_plan.rename' AND details LIKE '#$p %'")[0], 1);
$mk1 = function (string $g, string $rid) use ($do) { return $do('content_plan', ['action' => 'create', 'data' => json_encode(['goal' => $g, 'count' => 2]), 'rid' => $rid])['id'] ?? 0; }; $i1 = $mk1('once only', 'r1'); $is('same data once', [$i1 > 0, $mk1('once only', 'r2') === $i1], [true, true]);
$lk = "cpl_last_{$wid}_{$uid}"; $old = json_decode((string)$one("SELECT value FROM settings WHERE name = '$lk'")[0], true); $db->prepare('UPDATE settings SET value = ? WHERE name = ?')->execute([json_encode(['t' => time() - 7200] + $old), $lk]); $is('same request after two hours', $mk1('once only', $old['rid']), $i1); $is('a new request is a new plan', $mk1('once only', 'r9') !== $i1, true);
$is('long goal refused', $code('p=content_plan', ['action' => 'create', 'data' => json_encode(['goal' => str_repeat('ا', 3001), 'count' => 2])]), 422);
save_setting('cpl_part_' . $a, 'x'); save_setting('cpl_prev_' . $a, 'x'); [$rows] = cpl_plans_find('New ' . $p); $is('list counts', [(int)$rows[0]['ready'], (int)$rows[0]['approved']], [2, 2]); $do($u, ['action' => 'delete']); $is('nothing left behind', (int)$one("SELECT COUNT(*) FROM settings WHERE name IN ('cpl_part_$a', 'cpl_prev_$a')")[0], 0);
// content_plan-04: زميل بلا إدارة منشورات
$m2 = 'v2' . $mail; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Two', ?, ?, 'user')")->execute([$m2, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $u2 = (int)$db->lastInsertId();
$db->prepare('INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, "Writer", ?)')->execute([$wid, json_encode(['posts.view', 'posts.create', 'ai.use'])]); $rid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, ?, 'active')")->execute([$wid, $u2, 'r' . $rid]); @unlink($jar); $web('p=pref&lang=ar'); $web('p=login', ['_csrf' => $csrf($web('p=login')), 'email' => $m2, 'password' => 'Safe-pass-1']); $t = $csrf($web('p=content_plan'));
$p = $plan('topics', 'posts', 2); $a = $item($p, 1); $mine = $plan('topics', 'posts', 2, $u2); foreach (['rename' => ['name' => 'N' . uniqid()], 'deltopic' => ['id' => $a], 'pause' => [], 'resume' => [], 'stop' => [], 'skip' => ['id' => $a, 'on' => 1]] as $x => $e) $is("teammate $x", $do('content_plan&plan=' . $p, ['action' => $x] + $e)['ok'] ?? null, false);
$is('own plan', $do('content_plan&plan=' . $mine, ['action' => 'rename', 'name' => 'Mine' . uniqid()])['ok'] ?? null, true);
@unlink($jar); echo ($bad ? "$bad failed of $n\n" : "OK content: $n checks\n"); exit($bad ? 1 : 0);
