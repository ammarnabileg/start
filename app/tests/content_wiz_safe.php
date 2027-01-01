<?php
// معالج الخطة وقائمتها. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require $f;
$base = getenv('TEST_BASE2'); $mock = getenv('ZERNIO_BASE'); $bad = 0; $n = 0; $jar = tempnam(sys_get_temp_dir(), 'jar');
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$web = function (string $q, ?array $post = null, bool $follow = true) use ($base, $jar) {
    $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_TIMEOUT => 40];
    if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)];
    curl_setopt_array($c, $o); return html_entity_decode((string)curl_exec($c), ENT_QUOTES);
};
$csrf = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$db = db(); $mail = 'wiz' . getmypid() . '@test.invalid';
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
$cfg = function (string $q, ?string $j = null) use ($base, &$jar): array { $c = curl_init($base . '/index.php?p=content_plan' . $q); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $j ?? $jar, CURLOPT_COOKIEJAR => $j ?? $jar, CURLOPT_TIMEOUT => 40]); $h = (string)curl_exec($c); return [$h, preg_match('/window\.CP = (\{.*?\});<\/script>/s', $h, $m) ? (json_decode($m[1], true) ?: []) : []]; };
$st = function (int $i) use ($one) { return $one("SELECT status FROM cp_items WHERE id = $i")[0]; };
// الاعتماد للنص الذي رآه المستخدم
$p = $plan('review', 'done', 3); $ids = []; for ($i = 1; $i <= 3; $i++) $ids[] = (int)$item($p, $i, 'draft', "نص $i"); $ids = array_map('intval', $db->query("SELECT id FROM cp_items WHERE plan_id = $p ORDER BY seq")->fetchAll(PDO::FETCH_COLUMN));
$rv = []; foreach ($ids as $i) $rv[$i] = cpl_item($i)['rev']; $db->exec("UPDATE cp_items SET linkedin = 'نص جديد' WHERE id = {$ids[1]}");
$set = function (array $x) use ($do, $p) { return $do('content_plan&plan=' . $p, ['action' => 'set'] + $x); };
$r = $set(['ids' => json_encode($ids), 'status' => 'approved', 'sure' => 1, 'revs' => json_encode($rv)]); $is('changed text is not approved unseen', [$r['ok'] ?? null, $r['stale'] ?? 0, $st($ids[0]), $st($ids[1])], [false, 1, 'draft', 'draft']);
$rv[$ids[1]] = cpl_item($ids[1])['rev']; $r = $set(['ids' => json_encode($ids), 'status' => 'approved', 'sure' => 1, 'revs' => json_encode($rv)]); $is('seen text is approved', [$r['ok'] ?? null, $r['n'] ?? 0], [true, 3]);
$r = $set(['ids' => json_encode([$ids[0]]), 'status' => 'draft']); $is('status without versions still works', $r['ok'] ?? null, true);
// الواجهة تعرف صلاحية العضو
[$h, $c] = $cfg('&plan=' . $p); $is('owner flags', [$c['canManage'] ?? null, $c['canAi'] ?? null, $c['plan']['canEdit'] ?? null, $c['uid'] ?? null, strpos($h, 'id="cp-del"') !== false], [1, 1, 1, $uid, true]);
$mem = function (string $n, array $pm) use ($db, $wid, $base) { $db->prepare('INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, ?, ?)')->execute([$wid, $n, json_encode($pm)]); $r = 'r' . $db->lastInsertId(); $m = $n . getmypid() . '@test.invalid';
    $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute([$n, $m, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $id = (int)$db->lastInsertId(); $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, ?, 'active')")->execute([$wid, $id, $r]); $j = tempnam(sys_get_temp_dir(), 'jar');
    $g = function (string $q, ?array $d = null) use ($base, $j) { $c = curl_init($base . '/index.php?' . $q); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $j, CURLOPT_COOKIEJAR => $j, CURLOPT_FOLLOWLOCATION => true] + ($d ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($d)] : [])); return (string)curl_exec($c); };
    $g('p=pref&lang=ar'); $g('p=login', ['_csrf' => preg_match('/name="_csrf" value="([^"]+)"/', $g('p=login'), $x) ? $x[1] : '', 'email' => $m, 'password' => 'Safe-pass-1']); return [$id, $j]; };
[$eid, $ej] = $mem('wized', ['posts.view', 'posts.create', 'content.plan', 'ai.use']); [$h, $c] = $cfg('&plan=' . $p, $ej); $is('writer sees no approval tools', [$c['canManage'] ?? null, $c['canAi'] ?? null, $c['plan']['canEdit'] ?? null, strpos($h, 'id="cp-del"'), strpos($h, 'data-bulk='), strpos($h, 'id="cp-imp"')], [0, 1, 0, false, false, false]);
$p2 = $plan('topics', 'topics', 2, $eid); $is('own plan is editable', $cfg('&plan=' . $p2, $ej)[1]['plan']['canEdit'] ?? null, 1); [$h] = $cfg('', $ej); $is('list row tools follow the owner', [substr_count($h, 'data-prename class'), substr_count($h, 'data-predel class')], [1, 0]);
[, $nj] = $mem('wizno', ['posts.view', 'posts.create', 'content.plan']); [$h, $c] = $cfg('', $nj); $is('no AI permission is said up front', [$c['canAi'] ?? null, (bool)preg_match('/id="cp-go"[^>]* disabled/', $h), strpos($h, 'role="note"') !== false], [0, true, true]);
// حذف أفكار معًا ثم التراجع: تعود كلها بأرقامها وحالتها
$p = $plan('topics', 'topics', 4); for ($i = 1; $i <= 4; $i++) $item($p, $i, $i === 4 ? 'skipped' : 'pending'); $al = function () use ($db, $p) { return $db->query("SELECT id, seq, status FROM cp_items WHERE plan_id = $p ORDER BY seq")->fetchAll(PDO::FETCH_NUM); }; $b0 = $al(); $i4 = array_map('intval', array_column($b0, 0)); $q = 'content_plan&plan=' . $p;
$r = $do($q, ['action' => 'topicsdel', 'f' => json_encode(array_slice($i4, 1))]); $is('selected ideas deleted', [$r['ok'] ?? null, count($al())], [true, 1]);
$r = $do($q, ['action' => 'undeltopic', 'f' => json_encode(array_slice($i4, 1))]); $is('undo brings them all back', [$r['ok'] ?? null, $al() == $b0, (int)$one("SELECT cnt FROM cp_plans WHERE id = $p")[0]], [true, true, 4]);
$is('undo works once', $do($q, ['action' => 'undeltopic', 'f' => json_encode($i4)])['ok'] ?? null, false);
$do($q, ['action' => 'deltopic', 'id' => $i4[0]]); $is('undo of one idea', [$do($q, ['action' => 'undeltopic', 'id' => $i4[0]])['ok'] ?? null, $al() == $b0], [true, true]);
// الحالة نفسها نجاح، والمجدول لا يتغير
$p = $plan('review', 'done', 2); $item($p, 1, 'approved', 'نص'); $item($p, 2, 'scheduled', 'نص'); [$x1, $x2] = array_map('intval', $db->query("SELECT id FROM cp_items WHERE plan_id = $p ORDER BY seq")->fetchAll(PDO::FETCH_COLUMN)); $q = 'content_plan&plan=' . $p;
$is('same status is fine', $do($q, ['action' => 'set', 'ids' => json_encode([$x1]), 'status' => 'approved', 'sure' => 1])['ok'] ?? null, true); $is('scheduled stays', [$do($q, ['action' => 'set', 'ids' => json_encode([$x2]), 'status' => 'draft'])['ok'] ?? null, $st($x2)], [false, 'scheduled']);
// الإعدادات المحفوظة: النص كامل، والحد معلن
$fv = function (string $n, array $d = []) use ($do) { return $do('content_plan', ['action' => 'favsave', 'name' => $n, 'data' => json_encode($d)]); };
$r = $fv('أول', ['audience' => str_repeat('ج', 1400)]); $is('long audience kept', mb_strlen($r['favs'][0]['s']['audience'] ?? ''), 1400); for ($i = 2; $i <= 12; $i++) $r = $fv("إعداد $i"); $is('twelve saved', count($r['favs'] ?? []), 12);
$is('thirteenth is refused', $fv('زائد')['ok'] ?? null, false); $r = $fv('أول', ['tone' => 'ود']); $is('existing name updates', [count($r['favs'] ?? []), $r['favs'][0]['s']['tone'] ?? ''], [12, 'ود']);
// رقم الخطة في الرابط أرقام فقط
$code = function (string $q) use ($base, $jar) { $c = curl_init($base . '/index.php?p=content_plan&plan=' . $q); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar]); curl_exec($c); return curl_getinfo($c, CURLINFO_RESPONSE_CODE); };
$is('plan number', array_map($code, ['abc', $p . 'x', (string)$p, '', '99999999999999']), [404, 404, 200, 200, 404]); $is('bad number in an action', $do('content_plan&plan=' . $p . 'x', ['action' => 'status'])['ok'] ?? null, false);
// هدف وعنوان بحروف فعلية
$np = (int)$one("SELECT COUNT(*) FROM cp_plans WHERE workspace_id = $wid")[0]; $gl = []; foreach (["\u{200B}\u{200B}", '.', ' - '] as $g) $gl[] = $do('content_plan', ['action' => 'create', 'data' => json_encode(['goal' => $g, 'count' => 3])])['ok'] ?? null; $is('goal needs real letters', [$gl, (int)$one("SELECT COUNT(*) FROM cp_plans WHERE workspace_id = $wid")[0]], [[false, false, false], $np]);
$p2 = $plan('topics', 'topics', 0); $ta = function (string $x) use ($do, $p2) { return $do('content_plan&plan=' . $p2, ['action' => 'topicadd', 'f' => json_encode(['title' => $x])])['ok'] ?? null; }; $is('idea title needs real letters', [$ta("\u{200B}"), $ta('.'), $ta('فكرة')], [false, false, true]);
// لا زر تنزيل قبل أن تُكتب النصوص
$is('export shows when texts exist', [(bool)preg_match('/data-exp class="[^"]* hidden"/', $cfg('&plan=' . $p2)[0]), (bool)preg_match('/data-exp class="[^"]* hidden"/', $cfg('&plan=' . $p)[0])], [true, false]);
// صور الكاروسيل تتبع عناوينه، والتصميم لا يمحو صورة أحدث منه
$pic = function (int $c, int $w = 400, int $h = 500): string { $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, $c, 90, 120)); ob_start(); imagepng($im); return (string)ob_get_clean(); };
$put = function (int $c) use ($wid, $pic): int { $f = tempnam(sys_get_temp_dir(), 'wz'); file_put_contents($f, $pic($c)); $r = media_store_path($wid, $f, "w$c.png", 'image/png', media_ai_folder()); @unlink($f); return (int)$r['id']; };
$p3 = $plan('review', 'done', 2); $item($p3, 1, 'draft', 'نص'); $item($p3, 2, 'draft', 'نص'); [$ca, $im] = array_map('intval', $db->query("SELECT id FROM cp_items WHERE plan_id = $p3 ORDER BY seq")->fetchAll(PDO::FETCH_COLUMN));
$db->exec("UPDATE cp_plans SET opts = '{\"design_mode\":\"photo\"}' WHERE id = $p3"); $car = []; for ($i = 0; $i < 7; $i++) { $car[] = ['role' => 'R', 'title' => "عنوان $i", 'body' => 'b', 'visual' => 'v']; $db->exec("INSERT INTO cp_jobs (plan_id, item_id, workspace_id, kind, slide, status, result) VALUES ($p3, $ca, $wid, 'carousel', $i, 'done', '[" . $put(10 + $i) . "]')"); }
$db->prepare('UPDATE cp_items SET carousel = ? WHERE id = ?')->execute([json_encode($car), $ca]); cpl_jobs_finalize($ca, 'carousel'); $was = cpl_item($ca)['media_ids']; $is('every slide is delivered', count($was), 7);
$sv = function (array $c) use ($do, $p3, $ca) { return $do('content_plan&plan=' . $p3, ['action' => 'save', 'id' => $ca, 'f' => json_encode(['carousel' => $c])]); };
$car[1]['title'] = 'عنوان مختلف'; $r = $sv($car); $now = cpl_item($ca)['media_ids']; $is('edited slide title is printed again', [$r['ok'] ?? null, count($now), $now[1] !== $was[1], $now[0] === $was[0], isset($r['warn'])], [true, 7, true, true, false]);
$db->exec("UPDATE cp_plans SET opts = '{\"design_mode\":\"ai\"}' WHERE id = $p3"); $car[1]['title'] = 'عنوان ثالث'; $r = $sv($car); $is('drawn titles are not promised', [isset($r['warn']), cpl_item($ca)['media_ids'] === $now], [true, true]);
$m0 = $put(50); $db->prepare("UPDATE cp_items SET fmt = 'image', media_ids = ?, media_raw = ?, media_id = ? WHERE id = ?")->execute(["[$m0]", "[$m0]", $m0, $im]);
$dz = function (int $c, ?int $b) use ($do, $p3, $im, $pic) { return $do('content_plan&plan=' . $p3, ['action' => 'savecanvas', 'id' => $im, 'img' => 'data:image/png;base64,' . base64_encode($pic($c)), 'doc' => '{"objects":[]}'] + ($b === null ? [] : ['base' => $b])); };
$is('editor knows its image', $do('content_plan&plan=' . $p3, ['action' => 'getdoc', 'id' => $im])['base'] ?? null, $m0);
$r1 = $dz(60, $m0); $m1 = cpl_item($im)['media_ids'][0]; $r2 = $dz(70, $m0); $m2 = cpl_item($im)['media_ids'][0]; $r3 = $dz(70, null); $is('older design does not replace a newer image', [$r1['ok'] ?? null, $m1 !== $m0, $r2['ok'] ?? null, $r2['stale'] ?? 0, $m2 === $m1, $r3['ok'] ?? null, cpl_item($im)['media_ids'][0] !== $m1], [true, true, false, 1, true, true, true]);
$is('hand made design keeps its logo', $do('content_plan&plan=' . $p3, ['action' => 'logo', 'id' => $im, 'logo' => '{}'])['ok'] ?? null, false);
@unlink($jar); echo $bad ? "$bad failed of $n\n" : "OK content wizard: $n checks\n"; exit($bad ? 1 : 0);
