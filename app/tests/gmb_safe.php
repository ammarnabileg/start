<?php
// بيانات فرع Google: لا يضيع عمل زميل ولا وصف ولا عملة عند الحفظ. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (['campaigns', 'ai', 'ai_jobs', 'messages'] as $f) if (is_file(__DIR__ . "/../$f.php")) require_once __DIR__ . "/../$f.php";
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
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Gmb', 1, 'approved', 'active', NOW())")->execute(); $wid = (int)$db->lastInsertId();
foreach ([1, 2] as $w) { // موظفان بجلستين
    $mail = "gmb$w." . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute(["Msg $w", $mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]);
    $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $db->lastInsertId()]);
    $run($req($w, 'p=pref&lang=ar')); $run($req($w, 'p=login', ['_csrf' => $csrf($run($req($w, 'p=login'))), 'email' => $mail, 'password' => 'Safe-pass-1']));
}
save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']);
$GLOBALS['__ws_override'] = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch();

$free = function (string $n, ?array $p = null, array $x = []) { return ['freeFormServiceItem' => ['category' => 'cat1', 'label' => ['displayName' => $n] + $x]] + ($p ? ['price' => ['currencyCode' => $p[0], 'units' => (string)$p[1], 'nanos' => 0]] : []); };
$it = function (string $n, ?array $p = null, array $x = []) { return ['labels' => [['displayName' => $n, 'description' => 'd ' . $n]], 'attributes' => ($p ? ['price' => ['currencyCode' => $p[0], 'units' => (string)$p[1], 'nanos' => 0]] : []) + ['mediaKeys' => ['k ' . $n]]] + $x; };
$seed = function () use ($ctl, $free, $it) { $ctl(['log' => [], 'gmb' => ['d' => ['title' => 'Branch', 'phoneNumbers' => ['primaryPhone' => '+96550000000'], 'profile' => ['description' => 'old'], 'categories' => ['primaryCategory' => ['name' => 'categories/gcid:restaurant', 'displayName' => 'Restaurant']], 'regularHours' => ['periods' => [['openDay' => 'MONDAY', 'openTime' => ['hours' => 9], 'closeDay' => 'MONDAY', 'closeTime' => ['hours' => 17]]]]],
    'services' => [['structuredServiceItem' => ['serviceTypeId' => 'job1']], $free('حفلات', ['SAR', 50], ['description' => 'وصف']), $free('', ['SAR', 3]), $free('صيانة', ['USD', 7])],
    'menus' => [['labels' => [['displayName' => 'Menu']], 'sections' => [['labels' => [['displayName' => 'مشروبات']], 'items' => [$it('شاي', ['SAR', 5]), $it('قهوة', ['USD', 2]), ['labels' => [['displayName' => '']], 'x' => 1]]], ['labels' => [['displayName' => 'فارغ']], 'items' => []]]]], 'placeActionLinks' => [['name' => 'pa1', 'placeActionType' => 'ORDER', 'uri' => 'https://a.example/1', 'isEditable' => true]]]]); foreach (glob(sys_get_temp_dir() . '/aipush_*', GLOB_ONLYDIR) as $_) {} Zernio::$noCache = true; };
$form = function (int $w, string $action) use ($run, $req) { sleep(0); $h = $run($req($w, 'p=gmb_location&fresh=' . mt_rand())); if (!preg_match('#<form[^>]*data-gl="' . $action . '".*?</form>#s', $h, $m)) return ['_missing' => mb_substr(strip_tags($h), 0, 200)]; $o = []; preg_match_all('#<input[^>]*name="([^"]+)"[^>]*>#', $m[0], $l, PREG_SET_ORDER); foreach ($l as $x) if (strpos($x[0], 'checkbox') === false) $o[$x[1]] = preg_match('/value="([^"]*)"/', $x[0], $v) ? $v[1] : ''; preg_match_all('#<textarea[^>]*name="([^"]+)"[^>]*>(.*?)</textarea>#s', $m[0], $l, PREG_SET_ORDER); foreach ($l as $x) $o[$x[1]] = $x[2]; return $o; };
$save = function (int $w, array $p) use ($run, $req) { $r = $run($req($w, 'p=gmb_location', $p + ['ajax' => 1], true)); return json_decode($r, true) ?: ['raw' => mb_substr($r, 0, 300)]; };
$G = function () use ($ctl) { return $ctl()['gmb']; };
$seed(); $f = $form(1, 'services'); $is('page', [$f['services'] ?? $f, $f['src'] ?? null], ["حفلات | 50\nصيانة | 7", '1,3']);
$f['services'] = "حفلة | 50\nصيانة | 7\nجديدة | 9"; $f['src'] = '1,3,-'; $r = $save(1, $f); $sv = $G()['services'];
$is('03 04 21 renaming keeps the description, each price its currency, and what is not shown', [$r['ok'] ?? $r, count($sv), $sv[2]['freeFormServiceItem'], $sv[2]['price']['currencyCode'], $sv[3]['price']['currencyCode'], $sv[1]['price']['units']], [true, 5, ['category' => 'cat1', 'label' => ['displayName' => 'حفلة', 'description' => 'وصف']], 'SAR', 'USD', '3']);
$is('09 the save returns the next base and rows', [strlen($r['base'] ?? ''), $r['rows'] ?? null], [20, '2,3,4']);
$f['base'] = $r['base']; $f['src'] = $r['rows']; $f['services'] = "حفلة | 60\nصيانة | 7\nجديدة | 9"; $r = $save(1, $f); $is('and it saves again without a reload', [$r['ok'] ?? $r, $G()['services'][2]['price'], $G()['services'][2]['freeFormServiceItem']['label']['description']], [true, ['currencyCode' => 'SAR', 'units' => '60', 'nanos' => 0], 'وصف']);
$s2 = $ctl()['gmb']; $s2['services'][] = $free('زميل'); $ctl(['gmb' => $s2]); $f['base'] = $r['base']; $f['src'] = $r['rows']; $r = $save(1, $f); $is('01 a teammate change after my save is not overwritten', [$r['ok'] ?? null, count($G()['services'])], [false, 6]);
$f = $form(1, 'services'); $f['currency'] = 'KWD'; $save(1, $f); $is('03 a typed currency applies to all', array_values(array_unique(array_filter(array_map(function ($x) { return empty($x['freeFormServiceItem']['label']['displayName']) ? null : ($x['price']['currencyCode'] ?? null); }, $G()['services'])))), ['KWD']);
$seed(); $f = $form(1, 'menu'); $is('menu page', [$f['menu'] ?? $f, $f['src'] ?? null], ["مشروبات | شاي | 5\nمشروبات | قهوة | 2", '0.0,0.1']);
$f['menu'] = "ساخنة | شاي أخضر | 5\nحلويات | كعك | 3\nساخنة | قهوة | 2"; $f['src'] = '0.0,-,0.1'; $r = $save(1, $f); $mn = $G()['menus'][0]['sections'];
$is('05 renaming an item and its section keeps the picture and description', [$r['ok'] ?? $r, $r['rows'] ?? null, $mn[0]['labels'][0]['displayName'], $mn[0]['items'][0]['labels'][0], $mn[0]['items'][0]['attributes'], $mn[0]['items'][1]['attributes']['price']['currencyCode'], $mn[0]['items'][2]['x'] ?? null, end($mn)['labels'][0]['displayName']], [true, '0.0,1.0,0.1', 'ساخنة', ['displayName' => 'شاي أخضر', 'description' => 'd شاي'], ['price' => ['currencyCode' => 'SAR', 'units' => '5', 'nanos' => 0], 'mediaKeys' => ['k شاي']], 'USD', 1, 'فارغ']);
$seed(); $a = $form(1, 'services'); $b2 = $form(2, 'services'); $a['services'] = "حفلات | 50\nصيانة | 7\nمن أحمد"; $b2['services'] = "حفلات | 50\nصيانة | 7\nمن سارة"; $a['src'] = $b2['src'] = '1,3,-';
$l = array_map(function ($x) { return json_decode($x, true)['ok'] ?? null; }, $both([$req(1, 'p=gmb_location', $a + ['ajax' => 1], true), $req(2, 'p=gmb_location', $b2 + ['ajax' => 1], true)])); sort($l); $is('02 two members together: one saves, the other is told', $l, [false, true]);
$seed(); $f = $form(1, 'basic'); $f['description'] = 'نصي'; $r = $save(1, $f); $is('basic', [$r['ok'] ?? $r, strlen($r['base'] ?? '')], [true, 20]);
$f = $form(1, 'hours'); $f['open[MONDAY]'] = 1; $p = []; parse_str(http_build_query($f), $p); $p = array_diff_key($f, array_flip(array_filter(array_keys($f), function ($k) { return strpos($k, '[') !== false; }))) + ['open' => ['MONDAY' => 1, 'TUESDAY' => 1], 'from' => ['MONDAY' => ['08:00', '10:00', '12:00', '14:00', '16:00'], 'TUESDAY' => ['20:00']], 'to' => ['MONDAY' => ['09:00', '11:00', '13:00', '15:00', '17:00'], 'TUESDAY' => ['02:00']]]; $r = $save(1, $p); $is('14 five periods stay', [$r['ok'] ?? $r, count($G()['d']['regularHours']['periods'] ?? []), strlen($r['base'] ?? '')], [true, 6, 20]);
$h = $run($req(1, 'p=gmb_location')); preg_match('#name="action" value="action_edit">.*?name="sig" value="([^"]+)"#s', $h, $m); $x = ['_csrf' => $csrf($h), 'loc' => 'acc_gb1|l1', 'action' => 'action_edit', 'name' => 'pa1', 'sig' => $m[1] ?? '', 'uri' => 'https://a.example/mine'];
$is('13 a link a teammate changed is not overwritten', [$save(1, $x + ['was' => 'https://a.example/other'])['ok'] ?? null, $save(1, $x + ['was' => 'https://a.example/1'])['ok'] ?? null, $G()['placeActionLinks'][0]['uri']], [false, true, 'https://a.example/mine']);
echo $bad ? "$bad failed of $n\n" : "OK google location: $n checks\n"; exit($bad ? 1 : 0);
