<?php
// المنافسون: قراءة السعر والعملة، والروابط، والتعديل المتزامن. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (['ai', 'ai_jobs'] as $f) if (is_file(__DIR__ . "/../$f.php")) require_once __DIR__ . "/../$f.php";
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $jar = tempnam(sys_get_temp_dir(), 'jar');
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$req = function (string $q, ?array $post = null, string $j = '') use ($base, $jar) {
    $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $j ?: $jar, CURLOPT_COOKIEJAR => $j ?: $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40];
    if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)];
    curl_setopt_array($c, $o); return $c;
};
$web = function (string $q, ?array $post = null) use ($req) { return html_entity_decode((string)curl_exec($req($q, $post)), ENT_QUOTES); };
$csrf = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : (preg_match('/csrf"?\s*:\s*"([^"]+)"/', $h, $m) ? $m[1] : ''); };
// 04: العملة
foreach (['100 د.ب' => 'BHD', '100 BHD' => 'BHD', 'BD 12.500' => 'BHD', '100 JOD' => 'JOD', '15 دينار أردني' => 'JOD', '50 ر.ع' => 'OMR', '100 دينار كويتي' => 'KWD', '5 د.ك' => 'KWD', '20 KD' => 'KWD', '100 دينار' => 'DINAR', '85 ريال' => 'RIAL', '85 ر.س' => 'SAR', '100SR' => 'SAR', '200 ج.م' => 'EGP', '30 د.إ' => 'AED', '$27' => 'USD', 'عود بخور 50' => '', 'تصوير سيارات 90' => '', '100' => ''] as $p => $c) $is("currency of $p", comp_price_cur((string)$p), $c);
$is('dinar alone may be Kuwaiti, never dollars', [comp_cur_diff('5 دينار', '5 د.ك'), comp_cur_diff('5 دينار', '$5'), comp_cur_diff('100 BHD', '27 USD'), comp_cur_diff('100', '27 USD')], [false, true, true, false]);
// 05: الأرقام
foreach (['1.250,00 €' => 1250.0, '1,250.50 SAR' => 1250.5, '٨٥ ريال' => 85.0, '١٬٢٥٠٫٥ ريال' => 1250.5, '49,99 €' => 49.99, '1.250 €' => 1250.0, '1.250 KWD' => 1.25, '12.500 د.ب' => 12.5, '1,250 KWD' => 1250.0, '1.234.567' => 1234567.0, '0.500 BHD' => 0.5, '1.25 SAR' => 1.25, 'من 99 إلى 150 ريال' => 99.0, '150' => 150.0] as $p => $v) $is("price $p", comp_price_num((string)$p), $v);
$is('no number', comp_price_num('اتصل بنا'), null); $is('range', [comp_price_range('99 - 150 ريال'), comp_price_range('99 ريال – 150 ريال'), comp_price_range('1.250,00 - 1.500,00 €')], [[99.0, 150.0], [99.0, 150.0], [1250.0, 1500.0]]);
// 02: التغييرات
$df = function (string $a, string $b) { $f = function ($p) { return ['ok' => 1, 'services' => ['x' => ['name' => 'Cleaning', 'price' => $p]]]; }; $e = comp_diff($f($a), $f($b)); return $e ? [$e[0][0], strpos($e[0][2], '%') !== false] : []; };
$is('currency change is not a price cut', $df('100 SAR', '27 USD'), ['price', false]); $is('a real cut', $df('100 SAR', '80 SAR'), ['price_down', true]); $is('number to range', $df('99 ريال', '120 - 150 ريال'), ['price', false]);
$is('range up', $df('99 - 150 ريال', '120 - 180 ريال'), ['price_up', true]); $is('range wider', $df('99 - 150 ريال', '80 - 180 ريال'), ['price', false]); $is('only the writing changed', $df('1,250 SAR', '1250.00 SAR'), []); $is('dinar cut', $df('12.500 BHD', '10.250 BHD'), ['price_down', true]);
// الصفحة
$db = db(); $mail = 'comp' . getmypid() . '@test.invalid';
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Comp', ?, ?, 'user')")->execute([$mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Comp', ?, 'approved', 'active', NOW())")->execute([$uid]); $wid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $uid]);
$web('p=pref&lang=ar'); $web('p=login', ['_csrf' => $csrf($web('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']); $h = $web('p=competitors'); $t = $csrf($h); $is('page opens', $t !== '', true);
$add = function (string $nm, string $url, string $links = '') use ($db, $wid) { $db->prepare('INSERT INTO competitors (workspace_id, name, url, links) VALUES (?, ?, ?, ?)')->execute([$wid, $nm, $url, $links ?: null]); return (int)$db->lastInsertId(); };
$row = function (int $id) use ($db) { return $db->query("SELECT * FROM competitors WHERE id = $id")->fetch(); };
$L = function (int $k) { return implode("\n", array_map(function ($i) { return "https://instagram.com/zz$i"; }, range(1, $k))); };
$a = $add('ZZ A', 'https://zz-a.invalid', $L(8)); $b = $add('ZZ B', 'https://zz-b.invalid');
$ed = function (int $id, array $x) use ($row, $t) { $r = $row($id); return $x + ['_csrf' => $t, 'action' => 'edit', 'id' => $id, 'name' => $r['name'], 'url' => $r['url'], 'links' => (string)$r['links'], 'note' => (string)$r['note']]; };
$web('p=competitors', $ed($a, ['note' => 'new note'])); $is('01 eight links stay', [$row($a)['note'], count(explode("\n", (string)$row($a)['links']))], ['new note', 8]);
$h = $web('p=competitors', $ed($a, ['links' => $L(9), 'note' => 'nine'])); $is('01 nine are refused with a message', [strpos($h, 'الحد الأقصى 8 روابط') !== false, $row($a)['note']], [true, 'new note']);
$h = $web('p=competitors', ['_csrf' => $t, 'action' => 'links', 'id' => $a, 'links' => $L(9)]); $is('01 same limit in the tab', [strpos($h, 'الحد الأقصى 8 روابط') !== false, count(explode("\n", (string)$row($a)['links']))], [true, 8]);
$is('01 same limit when adding', isset(comp_add($wid, 'ZZ N', 'https://zz-n.invalid', $L(9))['err']), true);
$g = 'https://maps.app.goo.gl/abc'; $h = $web('p=competitors', ['_csrf' => $t, 'action' => 'maps_save', 'id' => $a, 'maps' => "$g\nzzz\nnotalink"]); $is('07 valid only, rejected shown', [(string)$row($a)['maps'], strpos($h, 'zzz') !== false, strpos($h, '"bad":2') !== false], [$g, true, true]);
$h = $web('p=competitors', ['_csrf' => $t, 'action' => 'maps_save', 'id' => $a, 'maps' => 'zzz']); $is('07 all wrong keeps the saved one', [(string)$row($a)['maps'], strpos($h, '"ok":false') !== false], [$g, true]);
$web('p=competitors', ['_csrf' => $t, 'action' => 'maps_save', 'id' => $a, 'maps' => '']); $is('07 can be emptied', $row($a)['maps'], null);
// 08: تعديلان معًا بجلستين
$jar2 = tempnam(sys_get_temp_dir(), 'jar'); curl_exec($req('p=pref&lang=ar', null, $jar2)); $lt = $csrf(html_entity_decode((string)curl_exec($req('p=login', null, $jar2)), ENT_QUOTES)); curl_exec($req('p=login', ['_csrf' => $lt, 'email' => $mail, 'password' => 'Safe-pass-1'], $jar2)); $t2 = $csrf(html_entity_decode((string)curl_exec($req('p=competitors', null, $jar2)), ENT_QUOTES));
for ($i = 0; $i < 4; $i++) { $u = "https://zz-same$i.invalid"; $mh = curl_multi_init(); $l = [$req('p=competitors', $ed($a, ['url' => $u])), $req('p=competitors', ['_csrf' => $t2] + $ed($b, ['url' => $u]), $jar2)]; foreach ($l as $c) curl_multi_add_handle($mh, $c); do { curl_multi_exec($mh, $on); curl_multi_select($mh, 0.2); } while ($on); foreach ($l as $c) curl_multi_remove_handle($mh, $c); curl_multi_close($mh); $is("08 one of two gets the site ($i)", count(array_filter([$row($a)['url'], $row($b)['url']], function ($x) use ($u) { return rtrim($x, '/') === $u; })), 1); }
// 09: يوم القراءة بتوقيت الشركة
$mk = function (string $tz) use ($db, $uid): int { $db->prepare("INSERT INTO workspaces (name, created_by, timezone, approval_status, sub_status) VALUES ('Tz', ?, ?, 'approved', 'active')")->execute([$uid, $tz]); $w = (int)$db->lastInsertId(); $db->prepare('INSERT INTO competitors (workspace_id, name, url) VALUES (?, ?, ?)')->execute([$w, 'ZZ tz', 'https://zz-tz.invalid']); return (int)$db->lastInsertId(); };
foreach (['Pacific/Kiritimati', 'Pacific/Pago_Pago', 'Asia/Riyadh'] as $tz) { $i = $mk($tz); comp_check($row($i)); $is("09 $tz", $db->query("SELECT day FROM competitor_site_days WHERE competitor_id = $i")->fetchColumn(), (new DateTime('now', new DateTimeZone($tz)))->format('Y-m-d')); }
// 10: الاستعلامات لا تزيد مع عدد المنافسين
$cs = function () use ($db): int { return (int)$db->query("SHOW GLOBAL STATUS LIKE 'Com_select'")->fetch()['Value']; }; $web('p=competitors'); $q0 = $cs(); $web('p=competitors'); $q1 = $cs() - $q0; $more = [];
for ($i = 0; $i < 12; $i++) { $more[] = $x = $add("ZZ m$i", "https://zz-m$i.invalid"); $db->prepare("INSERT INTO competitor_social (workspace_id, competitor_id, platform, url, handle, followers) VALUES (?, ?, 'instagram', ?, ?, ?)")->execute([$wid, $x, "https://instagram.com/zz$i", "zz$i", 100 + $i]); $sid = (int)$db->lastInsertId(); $db->prepare('INSERT INTO competitor_social_days (social_id, day, followers) VALUES (?, ?, 90)')->execute([$sid, gmdate('Y-m-d', time() - 9 * 86400)]); }
$web('p=competitors'); $q0 = $cs(); $web('p=competitors'); $q2 = $cs() - $q0; $is('10 twelve more competitors, no more queries', $q2 - $q1 <= 1, true); echo "competitors page selects: few = $q1, 12 more = $q2\n"; $is('10 same summary', [cs_card($more[3]), cs_cards([$more[3], $more[4]])[$more[4]]['g7']], [['n' => 1, 'followers' => 103, 'g7' => 13, 'plats' => ['instagram']], 14]);
// 11 و12 و13
kb_save($wid, 'services', ['rows' => [['name' => 'Zzwash deluxe carpets', 'price' => '100 SAR']]]); $db->prepare('UPDATE competitors SET snap = ? WHERE id = ?')->execute([json_encode(['ok' => 1, 'services' => ['zzwash carpets' => ['name' => 'Zzwash carpets', 'price' => '80 SAR']]]), $a]); $is('prices table shows our service next to theirs', strpos($web('p=competitors'), 'Zzwash deluxe carpets') !== false, true);
$j = json_decode($web('p=competitors', ['_csrf' => $t, 'action' => 'zzz', 'id' => $a, 'ajax' => 1]), true); $is('11 unknown action is an error', [$j['ok'], ($j['error'] ?? '') !== ''], [false, true]);
save_setting("ca_libr_$a", '{}'); save_setting("ca_libt_$a", '1'); comp_remove($wid, $a); $is('12 nothing left behind', (int)$db->query("SELECT COUNT(*) FROM settings WHERE name IN ('ca_libr_$a', 'ca_libt_$a')")->fetchColumn(), 0);
$is('13 link without https', comp_links_in('instagram.com/zz'), 'https://instagram.com/zz');
// سبب تعذّر القراءة بلغة القارئ، والقديم كما هو
$cid = comp_add($wid, 'ZZ E', 'https://zz-e.example.com', '')['id']; $c = ai_as_workspace($wid, fn() => comp_get($cid)); $db->prepare("INSERT INTO competitor_social (workspace_id, competitor_id, platform, handle, url, err) VALUES (?, ?, 'instagram', 'zz', 'https://instagram.com/zz', ?)")->execute([$wid, $cid, note('تعذّرت قراءة الحساب (%s)', 'FAILED')]);
save_setting("ca_err_$cid", note('تعذّرت قراءة مكتبة الإعلانات (%s)', 'FAILED')); save_setting("cg_err_$cid", 'سبب قديم'); $see = fn(string $l) => with_lang($l, function () use ($c, $cid) { $s = json_encode(ai_as_workspace((int)$c['workspace_id'], fn() => cs_report($cid)), JSON_UNESCAPED_UNICODE); return [ai_as_workspace((int)$c['workspace_id'], fn() => ca_report($c)['err']), ai_as_workspace((int)$c['workspace_id'], fn() => cg_report($c)['err']), strpos($s, t('تعذّرت قراءة الحساب (%s)', 'FAILED')) !== false, strpos($s, '\\"t\\"')]; });
$is('errors in Arabic', $see('ar'), ['تعذّرت قراءة مكتبة الإعلانات (FAILED)', 'سبب قديم', true, false]); $x = $see('en'); $is('errors in English', [preg_match('/[ء-ي]/u', $x[0]), strpos($x[0], 'FAILED') !== false, $x[1], $x[2], $x[3]], [0, true, 'سبب قديم', true, false]); // قراءة الموقع: السبب داخل النسخة المحفوظة
$db->prepare('UPDATE competitors SET url = ?, snap = NULL WHERE id = ?')->execute(['https://zz-er.invalid', $cid]); $chk = fn() => ai_as_workspace($wid, fn() => comp_check($row($cid))); $sn = fn() => json_decode((string)$row($cid)['snap'], true)['err'] ?? null; $pgx = function (string $l) use ($web) { $web('p=pref&lang=' . $l); return $web('p=competitors'); };
$chk(); $k = 'مش قادرين نوصل للموقع ده.'; $is('site error stored as a key', $sn(), note($k)); foreach (['en', 'ar'] as $l) { $h = $pgx($l); $is("site error on the page ($l)", [strpos($h, with_lang($l, fn() => t($k))) !== false, preg_match('/\{\\\\*"t\\\\*":/', $h)], [true, 0]); }
$chk(); $is('second failed read keeps the key', $sn(), note($k)); $is('one event text without JSON', (int)$db->query("SELECT COUNT(*) FROM competitor_events WHERE competitor_id = $cid AND (title LIKE '%{%' OR detail LIKE '%{%')")->fetchColumn(), 0);
$db->prepare('UPDATE competitors SET snap = ? WHERE id = ?')->execute([json_encode(['ok' => false, 'err' => 'سبب موقع قديم'], JSON_UNESCAPED_UNICODE), $cid]); $is('old site error stays', strpos($pgx('ar'), 'سبب موقع قديم') !== false, true); comp_remove($wid, $cid);
// 06
foreach (['http://127.0.0.1/', '10.0.0.5', 'http://[::1]/', 'http://2130706433/', 'http://0x7f.1/', 'http://srv.internal', 'printer.local', 'http://127.1/'] as $u) $is("06 refused $u", comp_url_in($u), null);
foreach (['zz-shop.com', 'http://3m.com', 'https://1st.example.sa/x', 'localhost.example.com'] as $u) $is("06 kept $u", comp_url_in($u) !== null, true);
echo $bad ? "comp_safe: $bad FAILED of $n\n" : "OK competitors: $n checks\n"; exit($bad ? 1 : 0);
