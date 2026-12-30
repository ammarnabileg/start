<?php
// المنافسات: التذكير المتوقف افتراضيًا، و«المسندة إليّ»، والنشاط الذي فيه فاصلة، والسحب بعد الفشل. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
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
$mail = 'td' . getmypid() . '@test.invalid';
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Kb', ?, ?, 'user')")->execute([$mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId();
$mk = function () use ($db, $uid): int { $db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Kb', ?, 'approved', 'active', NOW())")->execute([$uid]); $w = (int)$db->lastInsertId(); $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$w, $uid]); return $w; };
$wid = $mk();
$web('p=pref&lang=ar'); $web('p=login', ['_csrf' => $csrf($web('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']); $h = $web('p=tenders'); $t = $csrf($h); $is('page opens', $t !== '' && strpos($h, 'id="tnd"') !== false, true);
$post = function (string $a, array $x = [], bool $multi = false) use ($web, $t) { $r = $web('p=tenders', $x + ['_csrf' => $t, 'action' => $a], $multi); $p = strpos($r, '{'); return $p === false ? ['raw' => mb_substr($r, 0, 200)] : (json_decode(substr($r, $p), true) ?: ['raw' => mb_substr($r, 0, 200)]); };
$GLOBALS['__ws_override'] = $db->query('SELECT w.*, \'owner\' my_role FROM workspaces w WHERE id = ' . $wid)->fetch();
$day = fn(int $n) => fmt_date(gmdate('Y-m-d H:i:s', time() + 86400 * $n) . 'Z', 'Y-m-d');
$add = function (string $n, ?int $d, string $act = 'x') use ($db) { static $i = 0; $db->prepare("INSERT INTO tenders (src, ext_id, ref, name, agency, activity, type, country, deadline, first_seen, last_seen) VALUES ('etimad', ?, ?, ?, 'جهة', ?, 'عامة', 'SA', ?, NOW(), NOW())")->execute([992000000 + getmypid() * 10 + ++$i, 'TS' . getmypid() . $i, $n, $act, $d === null ? null : date('Y-m-d H:i:s', time() + 86400 * $d)]); return (int)$db->lastInsertId(); };
$a = $add('قريبة', 20); $b = $add('تُغلق غدًا', 1); $c = $add('قُدّمت', 1); $old = $add('انتهت', -90);
// market_index-01 و02: الخبر بالعربية والإنجليزية صفقة واحدة، والشركة باسميها سطر واحد
$D = function (int $id, string $ti, string $cl, string $wi, string $v, int $d, string $co = 'AE') { $c = mi_org($cl, $co, true); $w = mi_org($wi, $co, true); $x = mi_value($v, $co, $ti); return ['id' => $id, 'agg' => false, 'co' => $co, 'sec' => 'other', 'd' => 20000 + $d, 'usd' => $x ? round($x[0]) : 0, 'multi' => 0, 'est' => 0, 'cond' => 0, 'ck' => $c[0], 'cn' => $c[1], 'wk' => $w[0], 'wn' => $w[1], 'ti' => $ti, 'vt' => $v, 'tk' => [], 'wt' => []]; };
$one = function (array $r): array { return array_column(mi_merge_deals($r), 'id'); };
$is('mi-01 drilling', $one([$D(1, 'أدنوك للحفر تفوز بعقد حفر آبار', 'أدنوك البرية', 'أدنوك للحفر', '4.5 مليار دولار', 0), $D(2, 'Adnoc Drilling wins onshore wells deal', '', 'Adnoc Drilling', '$4.5 billion', 3)]), [1]);
$is('mi-01 unknown name by its letters', $one([$D(1, 'الحمراني تفوز بعقد مضخات', '', 'الحمراني', '300 مليون دولار', 0, 'KW'), $D(2, 'Al Hamrani secures pumps order', '', 'Hamrani', '$300 million', 2, 'KW')]), [1]);
$is('mi-01 kcpc', $one([$D(1, 'شركة الكويت لبناء المعامل والمقاولات توقع عقدًا', '', 'شركة الكويت لبناء المعامل والمقاولات', '200 مليون دولار', 0, 'KW'), $D(2, 'KCPC signs new work', '', 'KCPC', '$200 million', 1, 'KW')]), [1]);
$is('mi-01 other amount stays', $one([$D(1, 'أدنوك للحفر تفوز بعقد', '', 'أدنوك للحفر', '4.5 مليار دولار', 0), $D(2, 'Adnoc Drilling wins deal', '', 'Adnoc Drilling', '$1.2 billion', 3)]), [1, 2]);
$is('mi-01 other company stays', $one([$D(1, 'تريستار تفوز بعقد نقل', '', 'تريستار', '300 مليون دولار', 0), $D(2, 'Galfar wins road work', '', 'Galfar', '$300 million', 1)]), [1, 2]);
$is('mi-01 months apart stays', $one([$D(1, 'أدنوك للحفر تفوز بعقد', '', 'أدنوك للحفر', '4.5 مليار دولار', 0), $D(2, 'Adnoc Drilling wins deal', '', 'Adnoc Drilling', '$4.5 billion', 60)]), [1, 2]);
$is('mi-01 same language untouched', $one([$D(1, 'أدنوك للحفر توقع اتفاقية منصات بحرية متطورة', 'أدنوك البحرية', 'أدنوك للحفر', '300 مليون دولار', 0), $D(2, 'أدنوك للحفر تحصل على خدمات تكسير هيدروليكي', 'أدنوك البرية', 'أدنوك للحفر', '300 مليون دولار', 10)]), [1, 2]);
foreach ([['أدنوك للحفر', 'ADNOC Drilling Company', 'AE'], ['مِراس', 'Meraas', 'AE'], ['المجموعة المشتركة للمقاولات', 'Combined Group Contracting', 'KW'], ['الخريف', 'Alkhorayef Petroleum', 'SA'], ['نيسر', 'NESR', 'SA'], ['مدينة إكسبو دبي', 'Expo City Dubai', 'AE']] as [$x, $y, $z]) $is("mi-02 $y", mi_org($x, $z, true)[0], mi_org($y, $z, true)[0]);
$is('mi-02 others keep their names', [mi_org('شركة المراسلات', 'SA')[1], mi_org('مراسم الخليج', 'SA')[1]], ['شركة المراسلات', 'مراسم الخليج']);
// ترسيات العقود: الخبر المكرر بطاقة واحدة، والعدّ بالصفقات
$is('mi-01 one source, two awards', $one([['one' => 1] + $D(1, 'لجنة الشراء العليا ترسي مناقصة معدات', 'تنمية نفط عمان', 'أبراج', '', 0, 'OM'), ['one' => 1] + $D(2, 'لجنة الشراء العليا ترسي مناقصة معدات', 'تنمية نفط عمان', 'أبراج', '', 1, 'OM')]), [1, 2]);
$db->exec("DELETE FROM gcc_awards WHERE ext_id BETWEEN 991000000 AND 991000200"); $aws = [];
$aw = function (int $e, string $ti, string $win, string $v, string $co = 'SA', string $src = 'gnews') use ($db, &$aws) { $db->prepare("INSERT INTO gcc_awards (src, ext_id, country, title, client, winner, sector, value_text, awarded_at, published_at, first_seen, last_seen, url, detail) VALUES (?, ?, ?, ?, '', ?, '', ?, NULL, NOW(), NOW(), NOW(), 'https://example.invalid/', '{\"facts\":[[\"x\",\"y\"]],\"story\":[],\"scope\":\"\",\"sources\":[]}')")->execute([$src, 991000000 + $e, $co, $ti, $win, $v]); return $aws[] = (int)$db->lastInsertId(); };
$a1 = $aw(1, 'مجموعة زمرد ترسي عقود بناء جناح المعرض الدولي', '', ''); $a2 = $aw(2, 'مجموعة زمرد ترسي عقود بناء جناح المعرض الدولي بقيمة 977 مليون ريال', 'مقاولات الفيروز', '977 مليون ريال'); $a3 = $aw(3, 'مجموعة زمرد ترسي عقود بناء جناح المعرض الدولي بـ977 مليون ريال', '', '977 مليون ريال'); $a4 = $aw(4, 'هيئة أخرى ترسي توريد قوارب إنقاذ', 'بحار', '12 مليون درهم', 'AE');
mi_rows(true); $L = array_column(array_filter(tnd_awards_list('', 5000), fn($r) => in_array((int)$r['id'], $aws, true)), null, 'id'); $lead = array_key_first(array_diff_key($L, [$a4 => 1]));
$is('award-07 one card per deal', [count($L), (int)$L[$lead]['more'], (int)$L[$a4]['more'], $L[$lead]['winner'], $L[$lead]['value_text']], [2, 2, 0, 'مقاولات الفيروز', '977 مليون ريال']);
$is('award-07 counts deals', tnd_awards_counts()['all'], (int)$db->query('SELECT COUNT(*) FROM gcc_awards WHERE hidden = 0')->fetchColumn() - count(mi_award_dup()));
$h = $web('p=tender_awards&co=SA'); preg_match('~id="aw-data">(.*?)</script>~s', $h, $m); $J = json_decode($m[1] ?? '', true); $c13 = array_column($J['r'] ?? [], 13, 0); $is('award-07 page', [$c13[$lead] ?? null, count(array_intersect(array_keys($c13), $aws))], ['في 3 مصادر', count($J['r']) >= $J['n'] ? 2 : 1]);
$h = $web('p=tender_awards&id=' . $lead); $is('award-07 other coverage', strpos($h, 'الخبر نفسه في مصادر أخرى') !== false, true);
$web('p=tender_awards'); $m1 = mi_cache_get('aw_mine_' . $wid, 60); $web('p=tender_awards'); $is('award-13 matched once', [isset($m1['h']), $m1 === mi_cache_get('aw_mine_' . $wid, 60)], [true, true]);
for ($i = 10; $i < 130; $i++) $aw($i, 'ترسية رقم ' . md5((string)$i), 'فائز ' . md5('w' . $i), '', $i < 15 ? 'KW' : 'SA'); mi_rows(true);
$h = $web('p=tender_awards&co=KW'); preg_match('~id="aw-data">(.*?)</script>~s', $h, $m); $J = json_decode($m[1] ?? '', true); $is('award-14 a country link brings its rows only', [array_values(array_unique(array_column($J['r'], 5))), $J['n'] > count($J['r']), $J['pre']], [['KW'], true, 'KW||']);
$db->exec('DELETE FROM gcc_awards WHERE id IN (' . implode(',', $aws) . ')'); mi_rows(true);
// tender-02: المنتهية من زمن لا تُفهرس
$anon = fn(int $i) => (string)@file_get_contents($base . '/index.php?p=tender&id=' . $i); $is('tender-02', array_map(fn($i) => strpos($anon($i), 'noindex') !== false, [$a, $old]), [false, true]);
// 14
$act = 'أعمال تجربة، وصيانة, وتشغيل ' . getmypid(); $add('نشاط بفاصلة', 9, $act); save_setting('tnd_cfg_' . $wid, json_encode(['add' => ['قديمة، مجمّعة'], 'off' => []]));
$is('14 old saved list still split', tnd_cfg()['add'], ['قديمة', 'مجمّعة']); $post('kw_bulk', ['on' => '1', 'ws' => json_encode([$act])]); unset($GLOBALS['__settings']);
$is('14 activity kept whole', tnd_cfg()['add'], ['قديمة', 'مجمّعة', $act]); $post('kw_add', ['w' => 'واحدة، اثنتان']); unset($GLOBALS['__settings']); $is('14 typed words split', array_slice(tnd_cfg()['add'], -3), [$act, 'واحدة', 'اثنتان']);
$post('kw_bulk', ['on' => '0', 'ws' => json_encode([$act])]); unset($GLOBALS['__settings']); $is('14 can be removed', in_array($act, tnd_cfg()['add'], true), false);
// 15
$w = fn(int $id, string $op, string $v) => $post('work', ['id' => $id, 'op' => $op, 'v' => $v]);
$is('15 in time', $w($a, 'due', $day(2))['warn'] ?? null, ''); $is('15 past', ($x = $w($b, 'due', $day(-2)))['ok'] && $x['warn'] !== '', true); $is('15 after closing', ($x = $w($b, 'due', $day(9)))['ok'] && strpos($x['warn'], $day(1) === '' ? '-' : date('d/m/Y', strtotime($day(1)))) !== false, true); $is('15 saved anyway', $x['w']['due'] ?? '', $day(9));
foreach ([$a, $b, $c, $old] as $i) $w($i, 'owner', (string)$uid); $w($c, 'due', $day(1)); $post('applied', ['id' => $c]);
// 16
$nt = fn() => (int)$db->query("SELECT COUNT(*) FROM crm_notifs WHERE workspace_id = $wid AND kind = 'tender' AND body LIKE 'تذكير%'")->fetchColumn(); unset($GLOBALS['__settings']);
tnd_tick(); $is('16 off by default', [$nt(), tnd_cfg()['rem']], [0, false]); $post('cfg', ['min_days' => 2, 'freq' => 'off', 'rem' => '1']); unset($GLOBALS['__settings']); $is('16 turned on', tnd_cfg()['rem'], true);
tnd_tick(); $is('16 due in 2 days and closing tomorrow', $nt(), 2); tnd_tick(); $is('16 not twice', $nt(), 2); $w($a, 'due', $day(1)); tw_remind(); $is('16 new date reminds', $nt(), 3);
$txt = notif_text($db->query("SELECT * FROM crm_notifs WHERE workspace_id = $wid AND body LIKE 'تذكير: الموعد%' ORDER BY id DESC LIMIT 1")->fetch()); $is('16 text', strpos($txt, 'قريبة') !== false && strpos($txt, '%s') === false, true);
$post('cfg', ['min_days' => 2, 'freq' => 'off', 'rem' => '0']); unset($GLOBALS['__settings']); $w($a, 'due', $day(3)); tnd_tick(); $is('16 off again', $nt(), 3);
// 17
$h = $web('p=tenders'); preg_match('~id="tnd-data">(.*?)</script>~s', $h, $m); $J = json_decode($m[1] ?? '', true); $R = array_column($J['r'] ?? [], null, 0);
$is('17 count', preg_match('/data-cnt="mine"[^>]*>(\d+)</', $h, $m) ? $m[1] : '', '4'); $is('17 owner sent', [$R[$a][31][5] ?? 0, $R[$a][31][6] ?? ''], [$uid, $day(3)]); $is('17 old assigned tender is there', isset($R[$old]), true); $is('17 sort and filter', [strpos($h, 'data-mk-sort="wk"') > 0, strpos($h, 'data-f="own"') > 0], [true, true]);
// 18 و19: التراجع عن الإخفاء يعيد الحالة السابقة، ولا يلمس ما غيّره زميل بعده
$mk1 = fn(int $i) => tw_mark(tw_id($i)); $post('fav', ['id' => $a]); $r = $post('marks', ['m' => 'hidden', 'ids' => $a . ',' . $b]);
$is('18 previous states come back', $r['was'] ?? null, [(string)$a => 'fav', (string)$b => '']); $post('fav', ['id' => $b]); $u = $post('marks_undo', ['m' => 'hidden', 'was' => json_encode($r['was'] ?? [])]);
$is('18 undo', [$mk1($a), $mk1($b), array_keys($u['was'] ?? [])], ['fav', 'fav', [$a]]); $is('18 bad input', [$post('marks_undo', ['m' => 'x', 'was' => '{"1":""}'])['ok'] ?? 1, $post('marks_undo', ['m' => 'hidden', 'was' => ''])['ok'] ?? 1], [false, false]); $post('fav', ['id' => $a]); $post('fav', ['id' => $b]);
// 23: عدد الكلمة المضافة يعود مع الرد
$x = $post('kw_add', ['w' => 'كلمةلاتوجد' . getmypid()]); $is('23 count', array_values((array)($x['n'] ?? ['-'])), [0]); $post('kw_del', ['w' => 'كلمةلاتوجد' . getmypid()]);
// 24 و30 و32 و33
$is('24 types', [tnl_type('مناقصة عامة - للشركات المحلية'), tnl_type('نوع مجهول'), tnl_type('شراء مباشر')], ['Public tender - for local companies', '', 'Direct purchase']);
$is('30 link', strpos(notif_tender_url(['args' => json_encode(['3', 'x', '~100-200'])]), 'since=100') !== false && strpos(notif_tender_url(['args' => json_encode(['3', 'x', '~100-200'])]), 'to=200') !== false, true); $is('30 single stays', strpos(notif_tender_url(['args' => json_encode(['x', '#7'])]), 'open=7') !== false, true);
$old30 = tnd_cfg()['add']; $post('kw_add', ['w' => 'قريبة']); unset($GLOBALS['__settings']); $is('30 same set', in_array($a, array_column(tnd_new_between(date('Y-m-d H:i:s', time() - 3600), date('Y-m-d H:i:s', time() + 60)), 'id')), true); $is('30 page', strpos($web('p=tenders&since=' . (time() - 3600) . '&to=' . (time() + 60)), 'id="tnd-ix"') !== false, true);
$is('32 plural', array_map(fn($s) => tnd_ago($s), [30, 7200, 3 * 3600, 11 * 3600, 86400, 12 * 86400]), array_map(fn($x) => t($x[0], ...array_slice($x, 1)), [['منذ دقيقة'], ['منذ ساعتين'], ['منذ %s ساعات', 3], ['منذ %s ساعة', 11], ['منذ يوم'], ['منذ %s يومًا', 12]]));
$is('28 saved filters', array_intersect_key(tnd_ss_clean(['f' => ['df' => '2027-01-01', 'bk' => '500', 'zz' => '1']])['f'], ['df' => 1, 'bk' => 1, 'zz' => 1]), ['df' => '2027-01-01', 'bk' => '500']);
// 13: المصادر تُوجَّه إلى منفذ مغلق في نسخة الاختبار، فلا يخرج أي طلب إلى البوابات الحقيقية
$tf = __DIR__ . '/../modules/tender_feeds.php'; if (strpos(realpath($tf), sys_get_temp_dir()) === 0) { file_put_contents($tf, str_replace("tndf_curl((string)\$f['url'],", "tndf_curl('http://127.0.0.1:9/',", file_get_contents($tf), $sw)); $is('13 offline', $sw, 1); sleep(3); }
$q1 = $post('pull', ['co' => 'JO']); $q2 = $post('pull', ['co' => 'JO']); $is('13 failure can be retried the same day', [$q1['ok'] ?? null, $q2['error'] ?? 1], [false, $q1['error'] ?? 0]); $is('13 day not marked', tnd_live('tenders_pull_day_f_JO'), '');
// مركز المؤشرات والصفحة العامة
$is('mi-07 custom period', [mi_filters(['per' => 'c', 'from' => '2026-12-20', 'to' => '2026-12-01'])['from'], mi_filters(['per' => 'c'])['per'], mi_filters(['per' => 'c', 'from' => 'x', 'to' => '2026-12-01'])['per']], ['2026-12-01', '30', '30']);
$is('mi-17 alliance', [mi_show('Galfar وLarsen & Toubro'), mi_show('شركة نور وأبنائه')], ['Galfar + Larsen & Toubro', 'شركة نور وأبنائه']);
mi_rows(true); $f0 = mi_ix_tenders(['ix' => '1', 'fit' => '1'])[0]; $is('mi-04 same number', count($f0), count(mi_match()['ids'] ?? [])); $is('mi-12 stamp of what is shown', mi_shown(), (string)mi_rows()['st']);
$is('mi-07 views keep known filters only', (function () use ($web, $csrf) { $t = $csrf($web('p=market_index')); $r = json_decode($web('p=market_index', ['_csrf' => $t, 'action' => 'views', 'v' => json_encode([['n' => 'a', 'q' => 'co=SA&per=30&vs=AE&zz=1'], ['n' => ' ', 'q' => ''], 'x'])]), true); return $r['v'] ?? $r; })(), [['n' => 'a', 'q' => 'co=SA&vs=AE']]);
$hd = function (string $q) use ($base) { $c = curl_init($base . '/index.php?' . $q); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30]); return (string)curl_exec($c); };
$pg = $hd('p=tender&id=' . $a); $is('tender-04 no session for visitors', [stripos($pg, 'Set-Cookie: ZSESS') === false, stripos($pg, 'max-age=300') !== false, strpos($pg, 'application/ld+json') !== false], [true, true, true]);
$is('tender-05 login keeps the tender', stripos($hd('p=tender&id=' . $a . '&go=login'), 'p=login') !== false, true);
$sm = $hd('p=sitemap'); $is('tender-03 map has open only', [strpos($sm, 'id=' . $a . '<') !== false, strpos($sm, 'id=' . $old . '<') !== false], [true, false]);
$is('tender-06 limit then search bots pass', (function () use ($hd, $base, $a) { for ($i = 0; $i < 125; $i++) if (strpos($hd('p=tender&id=' . $a), ' 429 ') !== false) break; $b = @file_get_contents($base . '/index.php?p=tender&id=' . $a, false, stream_context_create(['http' => ['user_agent' => 'Googlebot/2.1']])); return [$i < 125, (bool)$b]; })(), [true, true]);
$db->exec("DELETE FROM login_attempts WHERE ip LIKE 'tnd:%'");
echo $bad ? "$bad of $n tender checks failed\n" : "OK tenders: $n checks\n"; exit($bad ? 1 : 0);
