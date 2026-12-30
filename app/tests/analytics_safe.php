<?php
// التحليلات: لا نص خام من المزوّد، ولا فائز من منشور واحد، ووسوم المعروض فقط. يُشغّل من run.sh على قاعدة اختبار
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
require_once __DIR__ . '/ed_role.php';
foreach (['campaigns', 'ai', 'ai_jobs', 'messages', 'connectors'] as $f) if (is_file(__DIR__ . "/../$f.php")) require_once __DIR__ . "/../$f.php";
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE3'); $mock = getenv('ZERNIO_BASE'); $bad = 0; $n = 0;
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 700) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$ctl = function (array $a = []) use ($mock) { $c = curl_init($mock . '/ctl'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($a ?: new stdClass())]); return json_decode((string)curl_exec($c), true); };
$db = db(); $jar = []; $tok = [];
$req = function (int $w, string $q, ?array $post = null, bool $aj = false) use ($base, &$jar) {
    $jar[$w] = $jar[$w] ?? tempnam(sys_get_temp_dir(), 'jar'); $c = curl_init($base . '/index.php?' . $q);
    $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar[$w], CURLOPT_COOKIEJAR => $jar[$w], CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40];
    if ($aj) $o += [CURLOPT_HTTPHEADER => ['X-Requested-With: fetch', 'Accept: application/json']];
    if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)];
    curl_setopt_array($c, $o); return $c;
};
$run = function ($c) { return html_entity_decode((string)curl_exec($c), ENT_QUOTES); };
$both = function (array $l) { $mh = curl_multi_init(); foreach ($l as $c) curl_multi_add_handle($mh, $c); do { curl_multi_exec($mh, $on); curl_multi_select($mh, 0.2); } while ($on); return array_map(function ($c) { return html_entity_decode((string)curl_multi_getcontent($c), ENT_QUOTES); }, $l); };
$csrf = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; };
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Analytics', 1, 'approved', 'active', NOW())")->execute(); $wid = (int)$db->lastInsertId();
foreach ([1, 2] as $w) { // موظفان بجلستين
    $mail = "anls$w." . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute(["Msg $w", $mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]);
    $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $db->lastInsertId()]);
    $run($req($w, 'p=pref&lang=ar')); $run($req($w, 'p=login', ['_csrf' => $csrf($run($req($w, 'p=login'))), 'email' => $mail, 'password' => 'Safe-pass-1']));
}
save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']);
$GLOBALS['__ws_override'] = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch();
foreach ([1, 2] as $w) $tok[$w] = $csrf($run($req($w, 'p=sms'))); $is('both signed in', $tok[1] !== '' && $tok[2] !== '', true);


$ctl(['an' => 1]);
$x = $db->prepare('INSERT INTO post_tags (workspace_id, post_id, tag) VALUES (?, ?, ?)'); foreach ([['anp0', 'ZZa'], ['anp1', 'ZZa'], ['other', 'ZZb']] as $r) $x->execute([$wid, $r[0], $r[1]]);
$is('28 only the tags of the posts shown', [an_tags_map(['anp0', 'none']), array_keys(an_tags_map()), an_tags_map([])], [['anp0' => ['ZZa']], ['anp0', 'anp1', 'other'], []]);
$pt = []; for ($i = 40; $i >= 0; $i--) $pt[] = ['date' => (new DateTime('now', new DateTimeZone(site_timezone())))->modify('-' . $i . ' days')->format('Y-m-d'), 'followers' => 1000 + 40 - $i - ($i === 0 ? 1 : 0)]; $f = function (int $n) use ($pt) { return round(an_follower_forecast(array_slice($pt, -$n), 30)['perDay'], 3); };
$is('20 the same growth in any period', [$f(10), $f(30), $f(41)], [1.0, 1.0, 1.0]);
$is('35 counts read well', array_map(function ($n) { return with_lang('ar', function () use ($n) { return an_posts_n($n); }); }, [0, 1, 2, 5]), ['لا منشورات', 'منشور واحد', 'منشوران', '5 منشورات']);
$is('35 points', strpos(with_lang('ar', function () { return t('بمعدل %s متابع في اليوم (انحدار خطي على آخر %s نقطة).', '1.0', 7); }), '7 نقاط') !== false, true);
$h = $run($req(1, 'p=analytics&tab=timing')); $is('19 three posts on three days: no winner', strpos($h, 'العينة غير كافية لاختيار يوم (3 منشورات)') !== false, true); $is('19 enough posts on two days: a winner', substr_count($h, 'الأفضل: ') >= 1, true);
$is('27 one cell of the grid takes the focus', [preg_match_all('/<td class="an-cell[^>]*tabindex="0"/', $h), preg_match_all('/<li class="an-cell[^>]*tabindex="0"/', $h) > 0], [1, true]);
$nm = []; foreach (['overview', 'posts', 'timing', 'audience', 'platforms'] as $t1) if (preg_match_all('/<table(?![^>]*(aria-label|role=))[^>]*>/', $run($req(1, 'p=analytics&tab=' . $t1)))) $nm[] = $t1; $is('40 every table has a name', $nm, []);
$ctl(['an' => 'err']); $q0 = '&from=' . date('Y-m-d', time() - 50 * 86400) . '&to=' . date('Y-m-d', time() - 40 * 86400); $raw = []; $msg = []; foreach (['posts', 'timing', 'overview'] as $t1) { $h = $run($req(2, 'p=analytics' . $q0 . '&tab=' . $t1)); if (preg_match('/boom|\(500\)/', $h)) $raw[] = $t1; if (strpos($h, 'تعذّر جلب هذا الجزء') !== false) $msg[] = $t1; } $is('25 no raw provider text, a clear message instead', [$raw, in_array('posts', $msg, true)], [[], true]);
$is('25 the message itself', with_lang('ar', function () { return an_try(function () { throw new ZernioException('Zernio boom', 500); }); }), [null, 'تعذّر جلب هذا الجزء من خدمة النشر. حدّث الصفحة بعد قليل.']);
$ctl(['an' => 0]);
// التقارير: حدود الأسبوع، والإعدادات المحفوظة، وتعارض الحفظ، وأسماء الجداول ومصادرها
$wk = function (string $cc) use ($db): array { $db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at, timezone) VALUES ('Wk', 1, 'approved', 'active', NOW(), 'Asia/Riyadh')")->execute(); $i = (int)$db->lastInsertId(); if ($cc !== '') save_setting('country_' . $i, $cc); $p = rp_period('last_week', 'Asia/Riyadh', '', '', $i); $q = rp_period('this_week', 'Asia/Riyadh', '', '', $i); return [date('D', strtotime($p['from'])), date('D', strtotime($p['to'])), $p['len'], date('D', strtotime($q['from'])), strtotime($q['from']) - strtotime($p['to']) === 86400 && $q['from'] <= $q['today']]; };
$is('reports-08 week by country', [$wk('SA'), $wk('EG'), $wk('AE'), $wk('')], [['Sun', 'Sat', 7, 'Sun', true], ['Sat', 'Fri', 7, 'Sat', true], ['Mon', 'Sun', 7, 'Mon', true], ['Sun', 'Sat', 7, 'Sun', true]]);
$sx = ['workspace_id' => $wid, 'recipients' => 'a@test.invalid', 'frequency' => 'weekly', 'last_sent' => gmdate('Y-m-d H:i:s')]; $n0 = rp_next_send($sx, 'Asia/Riyadh')->format('Y-m-d H'); save_setting('country_' . $wid, 'SA'); $nx = rp_next_send($sx, 'Asia/Riyadh'); $is('reports-08 sending stays on Monday', [$nx->format('D'), $nx->format('Y-m-d H') === $n0], ['Mon', true]);
$h = $run($req(1, 'p=reports')); $is('reports-08 the page says the week', strpos($h, 'الأسبوع في التقرير من الأحد إلى السبت') !== false, true);
$pp = function (int $w, array $d) use ($req, $run, &$tok): array { return (array)json_decode($run($req($w, 'p=reports', $d + ['_csrf' => $tok[$w]], true)), true); }; $sv = ['action' => 'preset_save', 'period' => 'custom', 'from' => '2026-01-01', 'to' => '2026-01-31', 'a' => ''];
$r = $pp(1, $sv + ['n' => 'Jan <b>']); $r2 = $pp(2, $sv + ['n' => 'Jan <b>']); $is('reports-12 the company sees it with its creator', [$r['ok'], count($r2['list']), $r2['list'][1]['by'], strpos($run($req(2, 'p=reports')), 'Jan \u003Cb\u003E') !== false], [true, 2, 'Msg 1', true]);
$is('reports-12 same name by the same person replaces', count($pp(1, ['to' => '2026-01-20'] + $sv + ['n' => 'Jan <b>'])['list']), 2); $is('reports-12 bad input refused', [$pp(1, ['n' => " \u{200b}"] + $sv)['ok'], $pp(1, ['to' => '2025-01-01', 'n' => 'x'] + $sv)['ok'], $pp(1, ['period' => 'zz', 'n' => 'x'] + $sv)['ok'], count(json_decode((string)$db->query("SELECT value FROM settings WHERE name = 'rp_presets_$wid'")->fetchColumn(), true))], [false, false, false, 2]);
$both(array_map(function ($i) use ($req, $sv, &$tok) { return $req($i % 2 + 1, 'p=reports', ['n' => "par$i", '_csrf' => $tok[$i % 2 + 1]] + $sv, true); }, range(1, 6))); $rl = (array)json_decode((string)$db->query("SELECT value FROM settings WHERE name = 'rp_presets_$wid'")->fetchColumn(), true); $is('reports-12 saves at the same time are all kept', count($rl), 8);
unset($GLOBALS['__settings']);
$e2 = (int)$db->query("SELECT user_id FROM workspace_users WHERE workspace_id = $wid ORDER BY user_id DESC LIMIT 1")->fetchColumn(); $db->exec("UPDATE workspace_users SET role = '" . ed_role((int)$wid) . "' WHERE workspace_id = $wid AND user_id = $e2");
$mine = array_values(array_filter($rl, function ($x) use ($e2) { return (int)$x['u'] === $e2; })); $oth = array_values(array_filter($rl, function ($x) use ($e2) { return (int)$x['u'] !== $e2; }));
$is('reports-12 a member deletes own only', [$pp(2, ['action' => 'preset_del', 'id' => $oth[0]['id']])['ok'] ?? null, $pp(2, ['action' => 'preset_del', 'id' => $mine[0]['id']])['ok'] ?? null], [false, true]);
$db->exec("UPDATE workspace_users SET role = 'owner' WHERE workspace_id = $wid AND user_id = $e2");
$bs = function (string $h): string { return preg_match('/name="base" value="(\w+)"/', $h, $m) ? $m[1] : ''; }; $b1 = $bs($run($req(1, 'p=reports'))); $b2 = $bs($run($req(2, 'p=reports'))); $sc = ['action' => 'save_schedule', 'frequency' => 'monthly', 'lang' => 'ar', 'view' => 'full'];
$run($req(1, 'p=reports', $sc + ['_csrf' => $tok[1], 'base' => $b1, 'recipients' => 'one@test.invalid'])); $h = $run($req(2, 'p=reports', $sc + ['_csrf' => $tok[2], 'base' => $b2, 'recipients' => 'two@test.invalid']));
$is('reports-13 an old page does not overwrite', [$b1 === $b2 && $b1 !== '', rp_schedule($wid)['recipients'], strpos($h, 'لم يُحفظ شيء') !== false], [true, 'one@test.invalid', true]);
$run($req(2, 'p=reports', $sc + ['_csrf' => $tok[2], 'base' => $bs($h), 'recipients' => 'two@test.invalid'])); $is('reports-13 after a refresh it saves', rp_schedule($wid)['recipients'], 'two@test.invalid');
$ctl(['an' => 2]); $nn = []; $hx = ''; foreach (['full' => '', 'exec' => '&view=exec', 'cmp' => '&view=cmp&from2=2026-01-01&to2=2026-01-20&a2='] as $k => $q0) { $h = $run($req(1, 'p=report_print&period=custom&from=' . date('Y-m-d', time() - 20 * 86400) . '&to=' . date('Y-m-d', time() - 86400) . $q0)); if ($k === 'exec') $hx = $h; if (strpos($h, '<table') === false || preg_match('/<table(?![^>]*(aria-label|role=))[^>]*>/', $h)) $nn[] = $k; } $is('reports-14 every table has a name', $nn, []);
$is('reports-10 each table says its source and range', [substr_count($hx, 'المصدر: مجموع خدمة النشر'), substr_count($hx, 'المصدر: قائمة المنشورات'), substr_count($hx, 'المدى: ')], [1, 1, 2]);
$ctl(['an' => 0]);
foreach ($jar as $f1) @unlink($f1);
echo $bad ? "$bad failed of $n\n" : "OK analytics: $n checks\n"; exit($bad ? 1 : 0);
