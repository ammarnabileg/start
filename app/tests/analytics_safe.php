<?php
// التحليلات: لا نص خام من المزوّد، ولا فائز من منشور واحد، ووسوم المعروض فقط. يُشغّل من run.sh على قاعدة اختبار
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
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
$pt = []; for ($i = 40; $i >= 0; $i--) $pt[] = ['date' => date('Y-m-d', time() - $i * 86400), 'followers' => 1000 + 40 - $i - ($i === 0 ? 1 : 0)]; $f = function (int $n) use ($pt) { return round(an_follower_forecast(array_slice($pt, -$n), 30)['perDay'], 3); };
$is('20 the same growth in any period', [$f(10), $f(30), $f(41)], [1.0, 1.0, 1.0]);
$is('35 counts read well', array_map(function ($n) { return with_lang('ar', function () use ($n) { return an_posts_n($n); }); }, [0, 1, 2, 5]), ['لا منشورات', 'منشور واحد', 'منشوران', '5 منشورات']);
$is('35 points', strpos(with_lang('ar', function () { return t('بمعدل %s متابع في اليوم (انحدار خطي على آخر %s نقطة).', '1.0', 7); }), '7 نقاط') !== false, true);
$h = $run($req(1, 'p=analytics&tab=timing')); $is('19 three posts on three days: no winner', strpos($h, 'العينة غير كافية لاختيار يوم (3 منشورات)') !== false, true); $is('19 enough posts on two days: a winner', substr_count($h, 'الأفضل: ') >= 1, true);
$is('27 one cell of the grid takes the focus', [preg_match_all('/<td class="an-cell[^>]*tabindex="0"/', $h), preg_match_all('/<li class="an-cell[^>]*tabindex="0"/', $h) > 0], [1, true]);
$nm = []; foreach (['overview', 'posts', 'timing', 'audience', 'platforms'] as $t1) if (preg_match_all('/<table(?![^>]*(aria-label|role=))[^>]*>/', $run($req(1, 'p=analytics&tab=' . $t1)))) $nm[] = $t1; $is('40 every table has a name', $nm, []);
$ctl(['an' => 'err']); $q0 = '&from=' . date('Y-m-d', time() - 50 * 86400) . '&to=' . date('Y-m-d', time() - 40 * 86400); $raw = []; $msg = []; foreach (['posts', 'timing', 'overview'] as $t1) { $h = $run($req(2, 'p=analytics' . $q0 . '&tab=' . $t1)); if (preg_match('/boom|\(500\)/', $h)) $raw[] = $t1; if (strpos($h, 'تعذّر جلب هذا الجزء') !== false) $msg[] = $t1; } $is('25 no raw provider text, a clear message instead', [$raw, in_array('posts', $msg, true)], [[], true]);
$is('25 the message itself', with_lang('ar', function () { return an_try(function () { throw new ZernioException('Zernio boom', 500); }); }), [null, 'تعذّر جلب هذا الجزء من خدمة النشر. حدّث الصفحة بعد قليل.']);
$ctl(['an' => 0]);
foreach ($jar as $f1) @unlink($f1);
echo $bad ? "$bad failed of $n\n" : "OK analytics: $n checks\n"; exit($bad ? 1 : 0);
