<?php
// مكتبة الوسائط: المجلد بالفهرس، والبحث الموحّد، والأعداد، والرفع الذي لا يجمّد بقية الصفحات. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (['ai', 'ai_jobs', 'ai_kb'] as $f) if (is_file(__DIR__ . "/../$f.php")) require_once __DIR__ . "/../$f.php";
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $jar = tempnam(sys_get_temp_dir(), 'jar'); $db = db();
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 0, 500) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$web = function (string $q, ?array $post = null, bool $multi = false) use ($base, $jar) {
    $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60];
    if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $multi ? $post : http_build_query($post)];
    curl_setopt_array($c, $o); return (string)curl_exec($c);
};
$csrf = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : (preg_match('/name="csrf-token" content="([^"]+)"/', $h, $m) ? $m[1] : ''); };
$mail = 'md' . getmypid() . '@test.invalid';
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Kb', ?, ?, 'user')")->execute([$mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId();
$mk = function () use ($db, $uid): int { $db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Kb', ?, 'approved', 'active', NOW())")->execute([$uid]); $w = (int)$db->lastInsertId(); $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$w, $uid]); return $w; };
$wid = $mk();
$web('p=pref&lang=ar'); $web('p=login', ['_csrf' => $csrf($web('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']); $h = $web('p=media'); $t = $csrf($h); $is('page opens', $t !== '' && strpos($h, 'id="media-page"') !== false, true);
$post = function (string $a, array $x = [], bool $multi = false) use ($web, $t) { $r = $web('p=media', $x + ['_csrf' => $t, 'action' => $a], $multi); $p = strpos($r, '{'); return $p === false ? ['raw' => mb_substr($r, 0, 200)] : (json_decode(substr($r, $p), true) ?: ['raw' => mb_substr($r, 0, 200)]); };
$list = function (string $q) use ($web) { $r = $web('p=media&ajax=list&' . $q); return json_decode(substr($r, (int)strpos($r, '{')), true) ?: ['raw' => mb_substr($r, 0, 200)]; };
$names = function (array $j) { $x = array_column($j['items'] ?? [], 'name'); sort($x); return $x; };
$ins = $db->prepare("INSERT INTO media_files (workspace_id, folder, name, mime, size, path, tags, created_at, deleted_at, sha1) VALUES (?,?,?,?,?,?,?,NOW() - INTERVAL ? MINUTE,?,?)");
$add = function (string $f, string $n, int $sz = 10, ?string $del = null, ?string $sha = null, string $tags = '', ?int $w = null) use ($ins, $wid) { static $i = 0; $ins->execute([$w ?? $wid, $f, $n, 'image/png', $sz, "x$i.png", $tags, ++$i, $del, $sha]); };
$add('', 'جذر.png', 5); $add('Ads', 'a1.png', 7, null, str_repeat('a', 40)); $add('Ads', 'a2.png', 9, null, str_repeat('a', 40)); $add('ads', 'small.png'); $add('Ads/2026', 'deep.png'); $add('أعمال', 'همزة.png'); $add('اعمال', 'بلا.png'); $add('Ads', 'gone.png', 100, date('Y-m-d H:i:s'));
// 06: كل مجلد بملفاته وحدها، والأحرف الكبيرة والهمزات تفرّق كما كانت
$is('06 folder exact', $names($list('loc=folder&f=Ads')), ['a1.png', 'a2.png']); $is('06 other case', $names($list('loc=folder&f=ads')), ['small.png']);
$is('06 hamza', [$names($list('loc=folder&f=' . urlencode('أعمال'))), $names($list('loc=folder&f=' . urlencode('اعمال')))], [['همزة.png'], ['بلا.png']]);
$is('06 search goes deep', $names($list('loc=folder&f=Ads&q=.png')), ['a1.png', 'a2.png', 'deep.png']);
$col = $db->query("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'media_files' AND COLUMN_NAME = 'folder'")->fetchColumn(); $is('06 migration ran', $col, 'utf8mb4_bin');
$big = $mk(); $v = []; for ($i = 0; $i < 3000; $i++) $v[] = "($big, 'F" . ($i % 100) . "', 'n$i.png', 'image/png', 1, 'p$i', NOW() - INTERVAL $i MINUTE)"; $db->exec('INSERT INTO media_files (workspace_id, folder, name, mime, size, path, created_at) VALUES ' . implode(',', $v)); $db->query('ANALYZE TABLE media_files')->fetchAll();
$x = $db->query("EXPLAIN SELECT * FROM media_files WHERE workspace_id = $big AND deleted_at IS NULL AND folder = 'F7' ORDER BY created_at DESC, id DESC LIMIT 200")->fetch(); $is('06 folder uses its index', [$x['key'], (int)$x['rows'] <= 60, strpos((string)$x['Extra'], 'filesort')], ['ws_folder', true, false]);
// 03 و07: العدد هو المعروض، والأعداد لا تُطلب مع كل تنقل
$j = $list('loc=every'); $is('03 every file shown', [count($j['items']), $j['total'], $j['counts']['all']], [7, 7, 7]);
$j = $list('loc=all'); $is('03 root shows its own', [$names($j), $j['folders']['']], [['جذر.png'], 1]);
$is('07 sums', [$j['usage'], $j['usageTrash'], $j['counts']['dup'], $j['counts']['trash']], [161, 100, 2, 1]); $is('07 folder counts', [$j['folders']['Ads'], $j['folders']['ads']], [2, 1]);
$j = $list('loc=folder&f=Ads&meta=0'); $is('07 moving asks for files only', [count($j['items']), isset($j['folders']), isset($j['counts']), isset($j['usage'])], [2, false, false, false]);
// 09
$add('S', 'أحمد في المكتب.png'); $add('S', 'x.png', 1, null, null, 'صورة الشركة، مستشفى'); $add('S', 'إعلان مُميّز.png'); $add('S', '100%_x.png');
foreach (['احمد' => 1, 'أحمد' => 1, 'صوره' => 1, 'صورة' => 1, 'مستشفي' => 1, 'اعلان مميز' => 1, 'إعلان' => 1, 'A1' => 1, '100%_' => 1, '%' => 1, '_' => 1, 'لايوجد' => 0] as $q => $c) $is("09 search $q", $list('loc=every&q=' . urlencode((string)$q))['total'] ?? null, $c);
$x = media_list($wid, ['q' => 'احمد']); $is('09 the assistant search too', count($x), 1);
$t0 = microtime(true); media_query($big, 'every', '', 'صوره', 'date', -1, 0, 200); $ms = (microtime(true) - $t0) * 1000; $is('09 3000 files under 200 ms', $ms < 200, true); echo '   search over 3000 files: ' . round($ms) . " ms\n";
$is('other company is not seen', $list('loc=every&q=n1.png')['total'], 0);
// 01: أثناء رفع متأخر تفتح بقية الصفحات فورًا
$lk = substr('sj_' . sha1('media_folders_' . $wid), 0, 60); $db->query('SELECT GET_LOCK(' . $db->quote($lk) . ', 5)')->fetchColumn();
$f = tempnam(sys_get_temp_dir(), 'md') . '.png'; $im = imagecreatetruecolor(9, 9); imagepng($im, $f);
$cs = []; $mh = curl_multi_init(); foreach (['up', 'page'] as $i => $k) { $c = curl_init($base . '/index.php?p=media' . ($i ? '&ajax=uses&id=1' : '')); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_TIMEOUT => 20] + ($i ? [] : [CURLOPT_POST => true, CURLOPT_POSTFIELDS => ['_csrf' => $t, 'action' => 'upload', 'folder' => 'NewF', 'files[0]' => new CURLFile($f, 'image/png', 'up.png')]])); $cs[$k] = $c; }
curl_multi_add_handle($mh, $cs['up']); $t0 = microtime(true); $go = false; $pg = 0; $fin = [];
do { curl_multi_exec($mh, $run); if (!$go && microtime(true) - $t0 > 0.7) { curl_multi_add_handle($mh, $cs['page']); $go = true; $run = 1; } while ($m = curl_multi_info_read($mh)) { $fin[$m['handle'] === $cs['up'] ? 'up' : 'page'] = microtime(true) - $t0; if ($m['handle'] === $cs['page']) $db->query('SELECT RELEASE_LOCK(' . $db->quote($lk) . ')')->fetchColumn(); } curl_multi_select($mh, 0.05); } while ($run || !$go);
$is('01 page opens during an upload', isset($fin['page'], $fin['up']) && $fin['page'] < $fin['up'] && $fin['page'] < 2.5, true); $r = json_decode((string)curl_multi_getcontent($cs['up']), true); $is('01 the upload completes', $r['ok'] ?? $r, true); @unlink($f);
// ---- الجولة الثالثة
$one = function (string $sql, array $a = []) use ($db) { $s = $db->prepare($sql); $s->execute($a); return $s->fetchColumn(); };
$mkf = function (string $f, string $n, string $m = 'image/png', ?string $body = null, array $x = []) use ($db, $wid, $uid) { static $i = 0; $p = 'r3_' . getmypid() . '_' . ++$i . '.bin'; if ($body !== null) { @mkdir(media_dir($wid), 0750, true); file_put_contents(media_dir($wid) . '/' . $p, $body); }
    $db->prepare('INSERT INTO media_files (workspace_id, folder, name, mime, size, path, tags, uploaded_by) VALUES (?,?,?,?,?,?,?,?)')->execute([$wid, $f, $n, $m, strlen((string)$body), $p, '', $x['by'] ?? $uid]); return (int)$db->lastInsertId(); };
$row = function (int $id) use ($db) { $s = $db->prepare('SELECT folder, name, deleted_at IS NOT NULL d, starred s FROM media_files WHERE id = ?'); $s->execute([$id]); $r = $s->fetch(PDO::FETCH_NUM); return $r ? [$r[0], $r[1], (int)$r[2], (int)$r[3]] : null; };
// 11: حذف المجلد ثم التراجع: الأماكن والأسماء والمجلدات الفرعية وروابط المشاركة
$db->exec("DELETE FROM media_shares WHERE workspace_id = $wid"); $a1 = $mkf('Up/Old', 'same.png'); $a2 = $mkf('Up/Old/Sub', 'in.png'); $a3 = $mkf('Up', 'same.png'); $post('folder', ['name' => 'Up/Old/Empty']);
$s1 = $post('share_create', ['folder' => 'Up/Old', 'days' => 7]); $s2 = $post('share_create', ['folder' => 'Up/Old/Sub', 'days' => 7]); $is('11 the question counts links', $post('used', ['list' => '', 'dirs' => json_encode(['Up/Old'])])['links'] ?? null, 1);
$j = $post('folder_delete', ['folder' => 'Up/Old']); $is('11 deleted', [$j['ok'], $j['links'], $row($a1)[0], $row($a1)[1], $row($a2)[0]], [true, 1, 'Up', 'same (2).png', 'Up/Sub']); $is('11 its link is closed', media_share_get($s1['token']), null);
$u = $post('folder_undo', ['tok' => $j['undo']]); $fo = array_map('strval', array_keys($list('loc=all')['folders'])); $is('11 undo', [$u['ok'], $row($a1), $row($a2)[0], $row($a3)[1], in_array('Up/Old/Empty', $fo, true), in_array('Up/Sub', $fo, true), in_array('Up/Empty', $fo, true)], [true, ['Up/Old', 'same.png', 0, 0], 'Up/Old/Sub', 'same.png', true, false, false]);
$is('11 links work again', [(media_share_get($s1['token']) ?: [])['folder'] ?? '', (media_share_get($s2['token']) ?: [])['folder'] ?? ''], ['Up/Old', 'Up/Old/Sub']); $is('11 undo once', $post('folder_undo', ['tok' => $j['undo']])['ok'], false);
$is('11 other company cannot undo', (function () use ($big, $j) { try { media_folder_undo($big, (string)$j['undo']); return 'done'; } catch (Throwable $e) { return 'no'; } })(), 'no');
// 12: النقل يعيد الاسم السابق لما تغيّر اسمه
$j = $post('move', ['ids' => [$a1], 'folder' => 'Up']); $is('12 former name', [$j['ok'], $j['was'], $row($a1)[1]], [true, [$a1 => 'same.png'], 'same (2).png']); $post('move', ['ids' => [$a1], 'folder' => 'Up/Old']); $post('rename', ['id' => $a1, 'name' => 'same.png']); $is('12 back', $row($a1), ['Up/Old', 'same.png', 0, 0]);
// 13
$is('13 tidy tags', $post('tags', ['id' => $a1, 'tags' => 'a,a,,a، #شعار , A,b  c'])['tags'] ?? null, 'a, شعار, b c'); $j = $post('tags', ['id' => $a1, 'tags' => implode(',', array_map(function ($i) { return 'tag number ' . $i; }, range(1, 60)))]); $is('13 too long is refused', [$j['ok'], $one('SELECT tags FROM media_files WHERE id = ?', [$a1])], [false, 'a, شعار, b c']);
// 14
foreach ([-5, 0, 366, '', '7x'] as $d) $is("14 days $d", $post('share_create', ['folder' => 'Up', 'days' => $d])['ok'], false);
$j = $post('share_create', ['folder' => 'Up', 'days' => 0, 'forever' => 1]); $is('14 explicit permanent', [$j['ok'], $one('SELECT expires_at FROM media_shares WHERE token = ?', [$j['token']])], [true, null]);
// 15: 200 ملف بعدد ثابت من الاستعلامات
$bat = []; for ($i = 0; $i < 200; $i++) $bat[] = $mkf('Bulk', "b$i.png"); $dupe = $mkf('Bulk2', 'b7.png'); $twice = $mkf('Bulk3', 'b9.png');
$q = function (callable $f) use ($db) { $c = function () use ($db) { return (int)$db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetchColumn(1); }; $a = $c(); $r = $f(); return [$r, $c() - $a - 1]; };
[$r, $c] = $q(function () use ($wid, $bat, $twice) { return media_move($wid, array_merge($bat, [$twice]), 'Bulk2'); }); $is('15 move', [$r, $c < 60, $row($bat[7])[1], $row($bat[9])[1], $row($twice)[1], $row($dupe)[1]], [201, true, 'b7 (2).png', 'b9.png', 'b9 (2).png', 'b7.png']); echo "   queries to move 201: $c\n";
[$r, $c] = $q(function () use ($wid, $bat) { return media_trash($wid, $bat); }); $is('15 trash', [$r, $c < 25, $row($bat[3])[2]], [200, true, 1]); $same = $mkf('Bulk2', 'b3.png');
[$r, $c] = $q(function () use ($wid, $bat) { return media_restore($wid, $bat); }); $is('15 restore', [$r, $c < 40, $row($bat[3]), $row($bat[4])[2]], [200, true, ['Bulk2', 'b3 (2).png', 0, 0], 0]);
$is('15 star', [$post('star', ['ids' => array_slice($bat, 0, 50), 'on' => 1])['n'], $row($bat[0])[3], $row($bat[60])[3]], [50, 1, 0]);
$g = $mkf('Bulk2', 'gone.png', 'image/png', 'zz'); $gp = media_file_path($wid, media_get($wid, $g)); $post('delete', ['ids' => array_merge([$g], array_slice($bat, 0, 100))]); $was = is_file($gp);
[$r, $c] = $q(function () use ($wid, $bat, $g) { return media_purge($wid, array_merge([$g], $bat)); }); $is('15 purge takes the trash only', [$r, $c < 15, $was, is_file($gp), $row($bat[0]), $row($bat[150])[2]], [101, true, true, false, null, 0]);
// 16
$db->exec("INSERT INTO media_files (workspace_id, folder, name, mime, size, path, starred, created_at) SELECT $big, folder, CONCAT('m', id, name), mime, size, path, id % 40 = 0, created_at - INTERVAL 3 DAY FROM media_files WHERE workspace_id = $big"); $db->query('ANALYZE TABLE media_files')->fetchAll();
foreach (['name' => 'ORDER BY name ASC, id ASC', 'date' => 'ORDER BY created_at DESC, id DESC', 'star' => 'AND starred = 1 ORDER BY created_at DESC, id DESC'] as $k => $o) { $x = $db->query("EXPLAIN SELECT * FROM media_files WHERE workspace_id = $big AND deleted_at IS NULL $o LIMIT 200")->fetch(); $is("16 $k without a sort", [strpos((string)$x['Extra'], 'filesort'), $x['key'] !== null], [false, true]); }
// 17: أرقام كل النتائج بلا الملفات
$r = $web('p=media&ajax=ids&loc=folder&f=Bulk2'); $j = json_decode(substr($r, (int)strpos($r, '{')), true); $is('17 all ids', [count($j['ids']), $j['more'], isset($j['items'])], [(int)$one("SELECT COUNT(*) FROM media_files WHERE workspace_id = ? AND folder = 'Bulk2' AND deleted_at IS NULL", [$wid]), false, false]);
$x = media_query_ids($big, 'every', '', '', 'date', -1, 0, 5000); $is('17 stops at the limit and says so', [count($x['ids']), $x['more']], [5000, true]);
// 24 و25
$t1 = tempnam(sys_get_temp_dir(), 'md'); $j = $post('upload', ['folder' => '', 'files[]' => new CURLFile($t1, 'text/plain', 'فارغ.txt')], true); $is('24 empty file', $j['error'] ?? null, 'فارغ.txt: الملف فارغ، حجمه صفر.');
file_put_contents($t1, '<svg xmlns="http://www.w3.org/2000/svg"></svg>'); $j = $post('upload', ['folder' => '', 'files[]' => new CURLFile($t1, 'image/svg+xml', 'logo.svg')], true); $is('25 svg suggests png', [$j['ok'], strpos((string)($j['error'] ?? ''), 'PNG') !== false], [false, true]);
// 26 و27: مسار المجلد مع الرفع، والاسم نفسه بحالة أحرف أخرى
file_put_contents($t1, 'hello ' . microtime()); $j = $post('upload', ['folder' => 'up/OLD/New', 'files[]' => new CURLFile($t1, 'text/plain', 'n.txt')], true); $is('26 27 upload joins the existing folder', $j['items'][0]['folder'] ?? null, 'Up/Old/New');
file_put_contents($t1, 'long ' . microtime()); $is('26 long path is refused', $post('upload', ['folder' => str_repeat('x', 121), 'files[]' => new CURLFile($t1, 'text/plain', 'n.txt')], true)['ok'], false);
$is('27 same name other case', [$post('folder', ['name' => 'BULK2'])['ok'], $post('folder_rename', ['from' => 'Up', 'to' => 'bulk2'])['ok'], $post('folder_rename', ['from' => 'Bulk2', 'to' => 'bULK2'])['ok'], $post('folder', ['name' => 'up/Fresh'])['folder'] ?? null], [false, false, true, 'Up/Fresh']);
// 28: مجلد تلقائي واحد مهما كانت اللغة
$is('28 one internal name', [media_auto_name($wid, 'مرفقات البريد'), $mkf('Email attachments', 'e.png') > 0, media_auto_name($wid, 'مرفقات البريد'), media_auto_name($wid, 'Email attachments'), media_auto_name($wid, 'أي مجلد')], ['مرفقات البريد', true, 'Email attachments', 'Email attachments', 'أي مجلد']);
// 29
$c = curl_init($base . '/index.php?p=media&ajax=zzz'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar]); $r = (string)curl_exec($c); $is('29 unknown request', [curl_getinfo($c, CURLINFO_HTTP_CODE), json_decode($r, true)['ok'] ?? null], [400, false]);
// 30
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Second Member', ?, 'x', 'user')")->execute(['m2' . $mail]); $u2 = (int)$db->lastInsertId(); $mine = $mkf('Up', 'by2.png', 'image/png', null, ['by' => $u2]);
$j = $list('loc=every&by=' . $u2); $is('30 one member', [$names($j), $j['items'][0]['by'], $j['people'][$u2] ?? null], [['by2.png'], $u2, 'Second Member']);
// 31: لقطة الفيديو تُقبل صورة فقط، وتُحذف مع الفيديو
$v = $mkf('', 'v.mp4', 'video/mp4', 'zz'); $im = imagecreatetruecolor(48, 27); $jp = tempnam(sys_get_temp_dir(), 'jp'); imagejpeg($im, $jp); $is('31 only an uploaded picture', [media_video_thumb($wid, $v, ['tmp_name' => $jp, 'error' => 0]), media_row(media_get($wid, $v))['vt']], [false, false]);
$mp = tempnam(sys_get_temp_dir(), 'mp'); file_put_contents($mp, "\0\0\0\x18ftypmp42\0\0\0\0mp42isom" . random_bytes(64)); $j = $post('upload', ['folder' => '', 'files[]' => new CURLFile($mp, 'video/mp4', 'clip.mp4'), 'vthumb' => new CURLFile($jp, 'image/jpeg', 'v.jpg'), 'vw' => 1920, 'vh' => 1080], true); $it = $j['items'][0] ?? [];
$is('31 thumb kept', [$it['kind'] ?? null, $it['vt'] ?? null, $it['w'] ?? null], ['video', true, 1920]); $r = $web('p=media&thumb=1&file=' . ($it['id'] ?? 0)); $is('31 thumb served', substr($r, 0, 2), "\xFF\xD8"); $tp = media_dir($wid) . '/thumbs/' . ($it['id'] ?? 0) . 'v.jpg'; $post('delete', ['ids' => [$it['id'] ?? 0]]); $post('purge', ['ids' => [$it['id'] ?? 0]]); $is('31 gone with it', is_file($tp), false);
// 32 و33
$j = $list('loc=all'); $is('32 by type adds up', array_sum($j['usageBy']), $j['usage']); $is('33 sizes', array_map('media_fmt_size', [0, 1, 1023, 1024, 1048576]), ['0', '1 B', '1023 B', '1 KB', '1 MB']);
// سطح المكتب: نسخ وقفل
$pn = tempnam(sys_get_temp_dir(), 'pn'); $im = imagecreatetruecolor(30, 30); imagesetpixel($im, 3, 3, 255); imagepng($im, $pn); $post('folder', ['name' => 'Desk/In']); $j = $post('upload', ['folder' => 'Desk', 'files[]' => new CURLFile($pn, 'image/png', 'd.png')], true); $d1 = (int)($j['items'][0]['id'] ?? 0);
$pt = fn(int $i) => (string)$db->query("SELECT path FROM media_files WHERE id = $i")->fetchColumn(); $j = $post('copy', ['ids' => [$d1], 'folder' => 'Desk']); $c1 = (int)($j['ids'][0] ?? 0);
$is('copy file: own name and own file', [$row($c1)[1] ?? 0, $pt($c1) !== $pt($d1), is_file(media_dir($wid) . '/' . $pt($c1))], ['d (2).png', true, true]);
$post('delete', ['ids' => [$c1]]); $post('purge', ['ids' => [$c1]]); $is('purging the copy keeps the original', is_file(media_dir($wid) . '/' . $pt($d1)), true);
$j = $post('copy', ['dirs' => json_encode(['Desk']), 'folder' => '']); $fo = array_keys($list('loc=all')['folders']); $is('copy folder with subfolders', [$j['dirs'] ?? 0, in_array('Desk (2)/In', $fo, true), $names($list('loc=folder&f=' . urlencode('Desk (2)')))], [['Desk (2)'], true, ['d.png']]);
$is('copy into itself refused', $post('copy', ['dirs' => json_encode(['Desk']), 'folder' => 'Desk/In'])['ok'], false); $o9 = $mk(); $db->exec("INSERT INTO media_files (workspace_id, folder, name, mime, size, path) VALUES ($o9, '', 'x.png', 'image/png', 1, 'zz.png')"); $is('copy from another company refused', $post('copy', ['ids' => [(int)$db->lastInsertId()], 'folder' => ''])['ok'], false);
$post('lock', ['ids' => [$d1], 'on' => 1]); $no = fn(string $a, array $x) => $post($a, $x)['ok'] ?? null;
$is('locked file stays', [$no('delete', ['ids' => [$d1]]), $no('move', ['ids' => [$d1], 'folder' => '']), $no('rename', ['id' => $d1, 'name' => 'z.png']), $no('folder_rename', ['from' => 'Desk', 'to' => 'Z']), $no('folder_delete', ['folder' => 'Desk']), $row($d1)], [false, false, false, false, false, ['Desk', 'd.png', 0, 0]]);
$is('unlock frees it', [$no('lock', ['ids' => [$d1], 'on' => '']), $no('rename', ['id' => $d1, 'name' => 'z.png'])], [true, true]);
$post('lock', ['dirs' => json_encode(['Desk/In']), 'on' => 1]); $is('locked folder and the one above', [$no('folder_rename', ['from' => 'Desk/In', 'to' => 'Q']), $no('folder_rename', ['from' => 'Desk', 'to' => 'Q']), $list('loc=all')['locks'] ?? 0, $no('move', ['ids' => [$d1], 'folder' => 'Desk/In']), $no('move', ['ids' => [$d1], 'folder' => 'Desk'])], [false, false, ['Desk/In'], true, false]);
$post('folder', ['name' => 'Designs']); $is('platform folder stays', [$no('folder_rename', ['from' => 'Designs', 'to' => 'Q']), $no('folder_delete', ['folder' => 'Designs'])], [false, false]);
$x = $post('props', ['dirs' => json_encode(['Desk'])]); $is('properties', [$x['n'] ?? 0, $x['sub'] ?? 0, ($x['size'] ?? 0) > 0], [1, 1, true]);
echo $bad ? "$bad failed of $n\n" : "OK: $n media checks\n"; exit($bad ? 1 : 0);
