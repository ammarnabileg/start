<?php
// قاعدة المعرفة: قراءة الملفات، والبحث فيها، وحفظ الصفوف المتغيرة وحدها. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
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
$mail = 'kb' . getmypid() . '@test.invalid';
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Kb', ?, ?, 'user')")->execute([$mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId();
$mk = function () use ($db, $uid): int { $db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Kb', ?, 'approved', 'active', NOW())")->execute([$uid]); $w = (int)$db->lastInsertId(); $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$w, $uid]); return $w; };
$wid = $mk();
$web('p=pref&lang=ar'); $web('p=login', ['_csrf' => $csrf($web('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']); $h = $web('p=knowledge'); $t = $csrf($h); $is('page opens', $t !== '' && strpos($h, 'id="kb-files"') !== false, true);
$post = function (string $a, array $x = [], bool $multi = false) use ($web, $t) { $r = $web('p=knowledge', $x + ['_csrf' => $t, 'action' => $a], $multi); $p = strpos($r, '{'); return $p === false ? ['raw' => mb_substr($r, 0, 200)] : (json_decode(substr($r, $p), true) ?: ['raw' => mb_substr($r, 0, 200)]); };
$up = function (string $name, string $body, array $x = []) use ($post) { $f = tempnam(sys_get_temp_dir(), 'kb'); file_put_contents($f, $body); $r = $post('kb_upload', $x + ['file' => new CURLFile($f, 'text/plain', $name)], true); unlink($f); return $r; };
$row = function (int $id) use ($db) { return $db->query("SELECT * FROM kb_files WHERE id = $id")->fetch(); };
// 05 و17
$ar = "الاسم,السعر\nغسيل سجاد فاخر,120 ريال\nتنظيف كنب,80 ريال";
$r = $up('prices.csv', iconv('UTF-8', 'CP1256', $ar)); $is('05 Windows Arabic is read', [$r['ok'] ?? null, strpos((string)($row((int)($r['id'] ?? 0))['content'] ?? ''), 'غسيل سجاد فاخر') !== false], [true, true]);
$r = $up('uni.txt', "\xFF\xFE" . mb_convert_encoding($ar . "\nغسيل ستائر,60 ريال", 'UTF-16LE', 'UTF-8')); $is('05 Unicode text is read', strpos((string)($row((int)($r['id'] ?? 0))['content'] ?? ''), 'تنظيف كنب') !== false, true);
$c0 = (int)$db->query("SELECT COUNT(*) FROM kb_files WHERE workspace_id = $wid")->fetchColumn();
foreach (['', 'x', "  \n a b c \n"] as $i => $b) { $r = $up("e$i.txt", $b); $is("17 empty file $i refused", isset($r['error']), true); }
$is('17 nothing stored', (int)$db->query("SELECT COUNT(*) FROM kb_files WHERE workspace_id = $wid")->fetchColumn(), $c0);
// 18
$r = $post('kb_save', ['section' => 'contact', 'd' => ['website' => ['x' => 1]]]); $is('18 array refused', [isset($r['error']), kb_get($wid)['contact']['website'] ?? ''], [true, '']);
$r = $post('kb_save', ['section' => 'faq', 'rows_json' => '[{"q":["a"],"a":"b"}]']); $is('18 array in a row refused', isset($r['error']), true);
$r = $post('kb_save', ['section' => 'faq', 'rows_json' => '["abc"]']); $is('18 text as a row refused', isset($r['error']), true);
// 14 و15 و16
$s = $post('kb_big_start', ['name' => 'big.pdf', 'size' => 5, 'fp' => 'big.pdf|5|1', 'total' => 10]); $id = (int)$s['id'];
$ap = function (int $a, int $b, string $x) use ($post, &$id) { return $post('kb_big_append', ['id' => $id, 'from' => $a, 'to' => $b, 'text' => $x]); };
$r = $ap(6, 9, 'skipped pages text here'); $is('14 no jump', [$r['ok'], $r['seek'] ?? null, $r['done'] ?? null, (int)$row($id)['read_done']], [false, true, 0, 0]);
$r = $ap(1, 5, 'zzpartial words about carpets number one'); $is('14 right place', [$r['ok'], $r['done']], [true, 5]);
$r = $ap(3, 8, 'overlap'); $is('14 overlap', [$r['ok'], $r['done']], [false, 5]); $r = $ap(1, 5, 'again'); $is('14 repeat adds nothing', [$r['ok'], $r['dup'] ?? null, (int)$db->query("SELECT COUNT(*) FROM kb_chunks WHERE file_id = $id")->fetchColumn()], [true, true, 1]);
$r = $ap(6, 11, 'too far'); $is('14 past the end', $r['ok'], false);
$r = $post('kb_big_finish', ['id' => $id]); $is('15 not complete', [$r['ok'], $row($id)['read_state']], [false, 'reading']);
$h = $web('p=knowledge'); $is('16 badge and button', [strpos($h, 'توقفت القراءة عند 5 من 10') !== false, strpos($h, 'kb-resume') !== false], [true, true]);
$is('16 not used in answers', [kb_relevant_chunks($wid, 'zzpartial carpets'), strpos(kb_map($wid)['text'], 'big.pdf')], [[], false]);
$s = $post('kb_big_start', ['name' => 'big.pdf', 'size' => 5, 'fp' => 'big.pdf|5|1', 'total' => 10]); $is('16 resumes', [(int)$s['id'], $s['done'], $s['resumed']], [$id, 5, true]);
$ap(6, 10, 'the last five pages'); $r = $post('kb_big_finish', ['id' => $id]); $is('15 complete', [$r['ok'], $row($id)['read_state'], count(kb_relevant_chunks($wid, 'zzpartial carpets'))], [true, 'done', 1]);
$is('16 badge gone', strpos($web('p=knowledge'), 'kb-resume'), false);
$s = $post('kb_big_start', ['name' => 'blank.pdf', 'size' => 5, 'fp' => 'blank', 'total' => 1]); $id = (int)$s['id']; $ap(1, 1, ' . '); $r = $post('kb_big_finish', ['id' => $id]); $is('17 blank big file leaves no row', [$r['ok'], $row($id)], [false, false]);
// 13: البحث بالفهرس يجد ما كان يجده الفحص الكامل
$r = $up('policy.txt', "سياسة الأسعار: كل الأسعار تشمل الضريبة\n\nالإرجاع خلال ١٤ يومًا بالفاتورة الأصلية\n\nالمدينة المنورة ومكة: التوصيل مجاني\n\nمقاس 45 متوفر فقط بالطلب والتأمين شامل"); $pid = (int)$r['id'];
$is('13 indexed and text kept', [(int)$row($pid)['chunked'], strpos($row($pid)['content'], 'الضريبة') !== false], [2, true]);
foreach (['اسعار', 'كم السعر والأسعار؟', 'المدينه المنوره', 'فاتورة', 'الارجاع', 'مقاس', '45', 'التامين'] as $x) $is("13 finds: $x", strpos(implode("\n", kb_relevant_chunks($wid, $x)), 'policy.txt') !== false, true);
$is('13 finds nothing for other words', array_filter(kb_relevant_chunks($wid, 'qqqq wwww'), function ($x) { return strpos($x, 'policy') !== false; }), []);
$g = $post('kb_file_get', ['id' => $pid]); $is('13 full text shown', [$g['chunked'], strpos($g['content'], 'مكة') !== false], [0, true]);
$post('kb_file_save', ['id' => $pid, 'content' => 'نص جديد عن خدمة التلميع بالبخار للسيارات']); $is('13 edit reaches answers', [count(kb_relevant_chunks($wid, 'تلميع البخار')) > 0, strpos(implode('', kb_relevant_chunks($wid, 'المدينة المنورة')), 'policy')], [true, false]);
$post('kb_file_toggle', ['id' => $pid, 'on' => '0']); $is('13 stopped file not used', strpos(implode('', kb_relevant_chunks($wid, 'تلميع البخار')), 'policy'), false);
$post('kb_file_delete', ['id' => $pid]); $is('13 no pieces left', (int)$db->query("SELECT COUNT(*) FROM kb_chunks WHERE file_id = $pid")->fetchColumn(), 0);
// ملفات من قبل الفهرسة
$w2 = $mk(); $ins = $db->prepare("INSERT INTO kb_files (workspace_id, name, mime, size, method, content, chars) VALUES (?, ?, 'text/plain', 1, 'text', ?, ?)");
$fill = ''; for ($i = 0; $i < 700; $i++) $fill .= "سطر رقم $i عن منتجات متنوعة وخدمات مختلفة للعملاء في كل الفروع. " . ($i % 10 === 9 ? "\n\n" : ''); 
for ($i = 0; $i < 60; $i++) { $tx = $fill . ($i === 47 ? "\n\nكلمة نادرة: زبرجد أخضر" : ''); $ins->execute([$w2, "f$i", $tx, mb_strlen($tx)]); }
$t0 = microtime(true); for ($k = 0; $k < 40 && (int)$db->query("SELECT COUNT(*) FROM kb_files WHERE workspace_id = $w2 AND chunked = 0")->fetchColumn(); $k++) { $f = kb_relevant_chunks($w2, 'زبرجد'); if (strpos(implode('', $f), '[f47]') === false) { $is("13 found while indexing $k", false, true); break; } }
$t1 = microtime(true); $m0 = memory_get_usage(); $f = kb_relevant_chunks($w2, 'عندكم زبرجد أخضر');
$t2 = microtime(true); kb_relevant_chunks($w2, 'السلام عليكم أريد معرفة أسعار الخدمات المختلفة وإمكانية الإرجاع والاستبدال والتأمين على البضائع أثناء الإجازات لو سمحتم أيضا'); $m2 = (microtime(true) - $t2) * 1000; echo sprintf("long question %.0f ms\n", $m2); $ms = (microtime(true) - $t1) * 1000;
echo sprintf("kb index: %d calls, %.1fs; then one question %.0f ms\n", $k, $t1 - $t0, $ms); $is('13 fast', [strpos($f[0] ?? '', '[f47]') === 0, $ms < 400], [true, true]);
// 21
kb_save($w2, 'services', ['rows' => array_map(function ($i) { return ['name' => "خدمة تنظيف متخصصة للمباني رقم $i", 'price' => '', 'details' => '']; }, range(1, 400))]);
kb_save($w2, 'faq', ['rows' => [['q' => 'هل يوجد ضمان على العمل؟', 'a' => 'نعم'], ['q' => 'متى تفتحون؟', 'a' => '9']]]);
$m = kb_map($w2, 'سعر رقم 373'); $is('21 every section is there', [strpos($m['text'], 'هل يوجد ضمان') !== false, strpos($m['text'], '[file:') !== false, strpos($m['text'], '#373 ') !== false, mb_strlen($m['text']) <= KB_MAP_MAX + 100, isset($m['paths']['services#400'])], [true, true, true, true, true]);
$m = kb_map($wid); $is('21 short map is whole', strpos($m['text'], 'more)'), false);
// 11
$rows = array_map(function ($i) { return ['q' => "سؤال $i", 'a' => str_repeat("جواب $i ", 30)]; }, range(0, 399));
$r = $post('kb_save', ['section' => 'faq', 'rows_json' => json_encode($rows), 'base' => '']); $is('11 first save', $r['ok'] ?? $r, true); $rev = $r['rev']; $have = function () use ($wid) { unset($GLOBALS['__kb_cache'][$wid]); return kb_get($wid)['faq']['rows']; };
$p = json_encode([[0, 9], ['q' => 'سؤال معدل', 'a' => 'x'], [11, 398], ['q' => 'جديد', 'a' => 'y']], JSON_UNESCAPED_UNICODE); $r = $post('kb_save', ['section' => 'faq', 'rows_patch' => $p, 'base' => $rev]); $k = $have();
$is('11 changed rows only', [$r['ok'] ?? $r, count($k), $k[9]['q'], $k[10]['q'], $k[11], $k[398]['q'], $k[399]['q'], strlen($p) < 5000], [true, 400, 'سؤال 9', 'سؤال معدل', $rows[11] = ['q' => 'سؤال 11', 'a' => trim($rows[11]['a'])], 'سؤال 398', 'جديد', true]); $rev2 = $r['rev'];
$r = $post('kb_save', ['section' => 'faq', 'rows_patch' => '[[0,1]]', 'base' => $rev]); $is('11 old version refused', [$r['conflict'] ?? null, count($have())], [true, 400]);
foreach (['[[0,400]]', '[[5,2]]', '[[-1,2]]', '"x"', '[5]'] as $x) { $r = $post('kb_save', ['section' => 'faq', 'rows_patch' => $x, 'base' => $rev2]); $is("11 wrong numbers $x ask for all", [$r['full'] ?? null, count($have())], [true, 400]); }
$r = $post('kb_save', ['section' => 'faq', 'rows_patch' => '[[2,3],[0,1]]', 'base' => $rev2]); $k = $have(); $is('11 order and delete', array_column($k, 'q'), ['سؤال 2', 'سؤال 3', 'سؤال 0', 'سؤال 1']);
$r = $post('kb_save', ['section' => 'faq', 'rows_patch' => '[]', 'base' => $r['rev']]); $is('11 emptied', [$r['ok'] ?? $r, $r['filled'], $have()], [true, false, []]);
// 12: القسم الكبير لا يُرسل مع الصفحة، ويصل كاملًا عند فتحه
$F = []; $S2 = []; $O2 = []; for ($i = 0; $i < 1500; $i++) $F[] = ['q' => "سؤال رقم $i", 'a' => "جواب <b>$i</b>"]; for ($i = 0; $i < 60; $i++) { $S2[] = ['name' => "خدمة $i", 'price' => (string)$i, 'details' => '', 'scope' => $i % 2 ? 'نطاق' : '']; $O2[] = ['offer' => "خدمة $i", 'audience' => "ج$i"]; }
kb_save($wid, 'faq', ['rows' => $F]); kb_save($wid, 'services', ['rows' => $S2]); kb_save($wid, 'pos_offers', ['rows' => $O2]);
$h = $web('p=knowledge'); $is('12 page is light', [strlen($h) < 300000, strpos($h, 'data-cold="1500"') !== false, strpos($h, 'سؤال رقم 7"') === false, substr_count($h, 'data-cold="60"')], [true, true, true, 2]); if (strlen($h) >= 300000) echo strlen($h), "\n";
$r = json_decode($web('p=knowledge&ajax=rows&k=faq'), true); $is('12 all rows arrive', [array_keys($r['sec'] ?? []), substr_count($r['sec']['faq']['html'] ?? '', 'class="kb-row '), strpos($r['sec']['faq']['html'] ?? '', 'جواب &lt;b&gt;1499&lt;/b&gt;') !== false, preg_match('/data-section="faq"[^>]*data-rev="' . preg_quote($r['sec']['faq']['rev'] ?? 'x', '/') . '"/', $h)], [['faq'], 1500, true, 1]);
$r = json_decode($web('p=knowledge&ajax=rows&k=pos_offers'), true); $is('12 services come with their cards', [array_keys($r['sec'] ?? []), substr_count($r['sec']['services']['html'] ?? '', 'kb-svc"')], [['services', 'pos_offers'], 60]);
$is('12 other sections refused', isset(json_decode($web('p=knowledge&ajax=rows&k=company'), true)['error']), true);
kb_save($wid, 'faq', ['rows' => array_slice($F, 0, 50)]); $is('12 fifty stay in the page', preg_match('/data-section="faq"[^>]*data-cold/', $web('p=knowledge')), 0);
// 23 و24: كلمات كاملة بحروف موحدة
foreach ([['اريد محامين', 'محامي', false], ['كلمت المحامي', 'محامي', true], ['ابلغ عنكم', 'أبلغ', true], ['عايز فلوسي!', 'فلوسي', true], ['وللمحامي حق', 'محامي', true], ['refund please', 'Refund', true], ['refunded', 'refund', true], ['refundable rate', 'refund', false], ['اريد مديركم', 'مدير', true], ['مديرية التعليم', 'مدير', false], ['x', '', false]] as $x) $is("23 {$x[0]} / {$x[1]}", kb_has_word($x[0], $x[1]), $x[2]);
$is('24 discounts and place', kb_intent('في مكانكم خصومات'), ['services', 'contact']); $is('24 part of a word', kb_intent('قرأت احكام المسابقة'), []);
foreach (['بكام الغسيل' => 'services', 'والأسعار؟' => 'services', 'بتفتحوا امتى' => 'hours', 'هيوصل لحد البيت' => 'policy', 'فين الفرع' => 'contact', 'do you deliver' => 'policy', 'يوم الجمعة' => 'hours', 'بالتقسيط' => 'policy'] as $q => $w) $is("24 $q", in_array($w, kb_intent($q), true), true);
// 31 و55
$r = $post('kb_save', ['section' => 'contact', 'base' => '', 'd' => ['website' => 'watad-example.com', 'mail' => 'a@b.co', 'phone' => '٠٥٠١٢٣٤٥٦٧']]); $is('31 good values', [$r['ok'] ?? $r, $r['soft'] ?? null, preg_match('/^\d\d:\d\d$/', (string)($r['at'] ?? ''))], [true, '', 1]);
$r = $post('kb_save', ['section' => 'contact', 'base' => $r['rev'], 'd' => ['website' => 'zz bad', 'mail' => 'nope', 'phone' => 'abc', 'social' => 'kept']]); unset($GLOBALS['__kb_cache'][$wid]); $k = kb_get($wid)['contact'];
$is('31 bad values keep the old ones', [$r['ok'] ?? $r, $r['soft'] !== '', $k['website'], $k['mail'], $k['phone'], $k['social']], [true, true, 'watad-example.com', 'a@b.co', '٠٥٠١٢٣٤٥٦٧', 'kept']);
// 27
$r = $post('kb_save', ['section' => 'contact', 'base' => 'old', 'd' => ['website' => 'x.com']]); $is('27 conflict shows the other side', [$r['conflict'] ?? null, $r['cur']['social'] ?? null, $r['last']['by'] ?? null, $r['rev'] !== ''], [true, 'kept', 'Kb', true]);
// 28 و29
$is('28 scope alone is empty', kb_filled(['rows' => [['name' => '', 'scope' => 'x']]], 'rows'), false); $is('29 defaults are not data', [kb_filled(['style' => [], 'langs' => [], 'lang_rule' => 'match', 'dialect' => 'match', 'emoji' => 'light', 'notes' => ''], 'tone'), kb_filled(['emoji' => 'none'], 'tone')], [false, true]);
// 25 و49
$r1 = $up('same1.txt', 'نص طويل كفاية عن الشركة وخدماتها'); $r2 = $up('same2.txt', 'نص طويل كفاية عن الشركة وخدماتها'); $is('25 same text once', [$r1['ok'] ?? $r1, $r2['same'] ?? null], [true, $r1['id']]);
$r = $up('same3.txt', 'نص طويل كفاية عن الشركة وخدماتها', ['replace' => $r1['id']]); $is('25 replace still works', $r['ok'] ?? $r, true);
$r = $up('old.xls', 'binary content of an old file'); $is('49 old Excel says what to do', strpos((string)($r['error'] ?? ''), 'xlsx') !== false, true);
// 42 و41
$db->prepare("INSERT INTO kb_files (workspace_id, name, mime, size, method, content, chunked, chars) VALUES (?, 'huge.txt', 'text/plain', 1, 'big', 'p', 1, 1100000)")->execute([$wid]); $hid = (int)$db->lastInsertId();
$ch = array_map(function ($i) { return ($i === 900 ? 'needle ' : '') . "part $i " . str_repeat('a', 890); }, range(1, 1300)); kb_chunks_put($wid, $hid, $ch);
$r = $post('kb_file_get', ['id' => $hid]); $is('41 first page only', [$r['paged'] ?? null, $r['pg'], $r['pages'], strlen(json_encode($r)) < 100000], [1, 0, 22, true]);
$r = $post('kb_file_get', ['id' => $hid, 'find' => 'needle']); $is('41 search finds the page', [$r['pg'] ?? $r, $r['hit'] ?? null, strpos((string)($r['content'] ?? ''), 'needle') !== false], [14, 900, true]);
$r = $post('kb_file_get', ['id' => $hid, 'find' => 'needle', 'after' => 900]); $is('41 search wraps', $r['hit'] ?? null, 900); $r = $post('kb_file_get', ['id' => $hid, 'find' => 'zzzz']); $is('41 nothing found', $r['none'] ?? null, 1);
$x = $web('p=knowledge', ['_csrf' => $t, 'action' => 'kb_file_get', 'id' => $hid, 'raw' => 1]); $is('41 whole text downloads', [substr_count($x, 'part '), strpos($x, 'part 1300 ') !== false], [1300, true]);
$is('42 limit is checked before writing', (bool)preg_match('/mb_strlen\(\$nc\) > 4000000\) \$json/', (string)file_get_contents(__DIR__ . '/../pages/knowledge.php')), true);
// 37
$r = $post('kb_rows_read', ['section' => 'services', 'text' => "السعر\tاسم الخدمة\tالقسم\n10\tغسيل\tمنازل\n20\tكي\t"]); $is('37 titles in any order', [$r['rows'][0] ?? $r, count($r['rows'] ?? [])], [['name' => 'غسيل', 'details' => '', 'price' => '10', 'scope' => 'منازل'] == ($r['rows'][0] ?? null) ? $r['rows'][0] : null, 2]);
$r = $post('kb_rows_read', ['section' => 'faq', 'text' => "هل يوجد ضمان؟\tنعم\nكم المدة؟\t\"سطر\nثان\""]); $is('37 no titles, cell with a new line', [count($r['rows'] ?? []), $r['rows'][1]['a'] ?? null], [2, "سطر\nثان"]);
$f = tempnam(sys_get_temp_dir(), 'kb'); file_put_contents($f, iconv('UTF-8', 'CP1256', "السؤال;الإجابة\nسؤال;جواب")); $r = $post('kb_rows_read', ['section' => 'faq', 'file' => new CURLFile($f, 'text/csv', 'a.csv')], true); unlink($f); $is('37 Windows CSV', $r['rows'] ?? $r, [['q' => 'سؤال', 'a' => 'جواب']]);
$r = $post('kb_rows_read', ['section' => 'company', 'text' => 'a']); $is('37 other sections refused', isset($r['error']), true);
// 51 و39
$w3 = $wid; $ids = []; for ($i = 0; $i < 120; $i++) { $db->prepare("INSERT INTO kb_files (workspace_id, name, mime, size, method, content, chars) VALUES (?, ?, 'text/plain', 1, 'text', 'c', 1)")->execute([$wid, "bulk $i.txt"]); $ids[] = (int)$db->lastInsertId(); }
$h = $web('p=knowledge'); $is('39 fifty files in the page', substr_count($h, 'class="kb-file ') - substr_count($h, 'data-auto="1"'), 50); $seen = []; for ($o = 0, $g = 0; $g < 9; $o += 50, $g++) { $j = json_decode($web("p=knowledge&ajax=files&off=$o"), true); preg_match_all('/data-id="(\d+)"/', $j['html'], $m); $seen = array_merge($seen, $m[1]); if (!$j['more']) break; }
$is('39 every file once', [count($seen), count(array_unique($seen))], array_fill(0, 2, (int)$db->query("SELECT COUNT(*) FROM kb_files WHERE workspace_id = $wid")->fetchColumn()));
$j = json_decode($web('p=knowledge&ajax=files&q=' . urlencode('bulk 11')), true); $is('39 search by name', substr_count($j['html'], 'class="kb-file '), 11);
$ex = json_encode($db->query("EXPLAIN SELECT id FROM kb_files WHERE workspace_id = $wid AND method <> 'auto_brief' ORDER BY id DESC LIMIT 51")->fetchAll()); $is('40 no sorting of every file', strpos($ex, 'filesort'), false);
$db->prepare("INSERT INTO kb_files (workspace_id, name, mime, size, method, content, chars) VALUES (?, 'other', 'text/plain', 1, 'text', 'c', 1)")->execute([$w2]); $oid = (int)$db->lastInsertId();
$r = $post('kb_files_bulk', ['op' => 'off', 'ids' => "{$ids[0]},{$ids[1]},$oid"]); $is('51 stop some, not another company', [count($r['ids'] ?? []), (int)$row($ids[0])['enabled'], (int)$row($oid)['enabled']], [2, 0, 1]);
$r = $post('kb_files_bulk', ['op' => 'delete', 'ids' => implode(',', $ids) . ",$oid"]); $is('51 delete', [count($r['ids'] ?? []), $row($ids[5]), (int)$row($oid)['id']], [120, false, $oid]);
// 43 و44 و45 و48
$post('kb_save', ['section' => 'focus', 'base' => '', 'd' => ['text' => 'سطر أول']]); kb_save($wid, 'focus', ['text' => 'سطر ثان'], true); $r = $post('kb_hist_list', ['section' => 'focus']); $hh = $r['items'][0] ?? null; $is('43 length is stored', [$hh['n'] ?? $r, (int)$db->query('SELECT chars FROM kb_history WHERE id = ' . (int)($hh['id'] ?? 0))->fetchColumn()], [7, 7]);
$r = $post('kb_hist_get', ['id' => $hh['id'] ?? 0]); $is('44 both versions', [$r['text'] ?? $r, $r['now'] ?? null], ['سطر أول', 'سطر ثان']);
$r = $post('kb_test', ['message' => ' ']); $is('45 empty message first', in_array($r['error'] ?? null, ['اكتب رسالة العميل أولًا.', "Write the customer's message first."], true), true);
$is('48 unknown export refused', [strpos($web('p=knowledge&export=pdf'), '# ') === 0, strpos($web('p=knowledge&export=pdf'), 'md') !== false], [false, true]);
$h = $web('p=knowledge'); $is('46 and 47 names for readers', [strpos($h, 'id="kb-out" class="mt-4" role="status"') !== false, strpos($h, 'aria-labelledby="kbs-h"') !== false], [true, true]);
echo $bad ? "$bad failed of $n\n" : "OK: $n knowledge checks\n"; exit($bad ? 1 : 0);
