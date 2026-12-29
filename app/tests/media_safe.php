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
echo $bad ? "$bad failed of $n\n" : "OK: $n media checks\n"; exit($bad ? 1 : 0);
