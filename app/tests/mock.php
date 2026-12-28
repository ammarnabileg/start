<?php
// خدمة نشر وذكاء اصطناعي وهمية للاختبار (php -S). تتجاهل profileId عمدًا في قائمة الحسابات لتختبر أن الـ API يفصل الشركات بنفسه
if (PHP_SAPI !== 'cli-server') exit;
$f = getenv('MOCK_STATE'); if (is_file($f . '.down')) { http_response_code(503); exit('{}'); } $fh = fopen($f, 'c+'); flock($fh, LOCK_EX); $s = json_decode(stream_get_contents($fh), true) ?: ['profiles' => [], 'accounts' => [], 'posts' => [], 'n' => 0, 'sent' => 0];
$m = $_SERVER['REQUEST_METHOD']; $u = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH); $b = json_decode(file_get_contents('php://input'), true) ?: []; $code = 200; $r = [];
$id = function ($p) use (&$s) { return $p . (++$s['n']); };
// مفتاح محدود بملف: يُرفض خارج ملفه كما تفعل الخدمة. قائمة الحسابات وحدها تبقى كاملة ليُختبر فصلنا نحن
$bearer = substr($_SERVER['HTTP_AUTHORIZATION'] ?? '', 7); $sk = null; foreach ($s['keys'] ?? [] as $k) if ($k['key'] === $bearer) $sk = $k;
$pf = function ($a) use (&$s) { return $s['accounts'][$a]['profileId']['_id'] ?? ''; }; $deny = false;
if ($sk) {
    $p = $sk['profileIds'][0]['_id'];
    if (strpos($u, '/v1/api-keys') === 0 || strpos($u, '/v1/profiles') === 0) $deny = true;
    if (preg_match('#^/v1/accounts/(\w+)$#', $u, $q) && $pf($q[1]) !== $p) $deny = true;
    if (isset($_GET['profileId']) && $_GET['profileId'] !== $p) $deny = true;
    foreach ((array)($b['platforms'] ?? []) as $x) if ($pf($x['accountId']) !== $p) $deny = true;
    if (preg_match('#^/v1/posts/(\w+)$#', $u, $q)) foreach ($s['posts'][$q[1]]['platforms'] ?? [] as $x) if ($pf($x['accountId']) !== $p) $deny = true;
} elseif (strpos($bearer, 'zrk_') === 0) { http_response_code(401); exit('{}'); }
elseif (strpos($u, '/v1/') === 0 && strpos($u, '/messages') === false) $s['main'][] = $m . ' ' . preg_replace('#(api-keys)/.*#', '$1/x', $u);
if ($deny) { $code = 403; $r = ['error' => 'outside this key']; }
elseif ($u === '/v1/api-keys' && $m === 'GET') $r = ['apiKeys' => array_map(function ($k) { unset($k['key']); return $k; }, array_values($s['keys'] ?? []))];
elseif ($u === '/v1/api-keys') {
    $wide = strpos($b['name'], 'wide') !== false; $k = ['id' => $id('key'), 'name' => $b['name'], 'scope' => $wide ? 'full' : $b['scope'], 'canCreateProfiles' => strpos($b['name'], 'maker') !== false || !empty($b['canCreateProfiles']), 'profileIds' => $wide ? [] : array_map(function ($x) { return ['_id' => $x, 'name' => 'x']; }, $b['profileIds']), 'disabledResourceGroups' => $b['disabledResourceGroups'], 'key' => 'zrk_' . bin2hex(random_bytes(24))];
    $s['keys'][$k['id']] = $k; $r = ['apiKey' => $k]; if (strpos($b['name'], 'lostkey') !== false && empty($s['lost'])) { $s['lost'] = 1; $code = 502; $r = []; }
}
elseif (preg_match('#^/v1/api-keys/(\w+)$#', $u, $q)) { unset($s['keys'][$q[1]]); }
elseif ($u === '/v1/profiles' && $m === 'GET') $r = ['profiles' => array_values($s['profiles'])];
elseif ($u === '/v1/profiles') { $x = ['_id' => $id('prof'), 'name' => $b['name']]; $s['profiles'][] = $x; $r = ['profile' => $x]; }
elseif ($u === '/v1/accounts') $r = ['accounts' => array_values($s['accounts'])];
elseif (preg_match('#^/v1/accounts/(\w+)$#', $u, $q)) { unset($s['accounts'][$q[1]]); }
elseif (preg_match('#^/v1/connect/(\w+)$#', $u, $q)) { $a = $id('acc'); $s['accounts'][$a] = ['_id' => $a, 'platform' => $q[1], 'displayName' => 'Shop ' . $a, 'username' => $a, 'isActive' => true, 'profileId' => ['_id' => $_GET['profileId']]]; $r = ['authUrl' => 'https://example.com/oauth']; }
elseif ($u === '/v1/media/presign') $r = ['uploadUrl' => 'http://' . $_SERVER['HTTP_HOST'] . '/put', 'publicUrl' => 'https://media.example.com/' . $id('m') . '.png'];
elseif ($u === '/v1/posts' && $m === 'GET') $r = ['posts' => array_slice(array_values(array_filter($s['posts'], function ($p) { return empty($_GET['status']) || $p['status'] === $_GET['status']; })), 0, 100)];
elseif ($u === '/v1/posts') {
    $s['sent']++;
    if (strpos($b['content'], 'REJECT') !== false) { $code = 422; $r = ['error' => 'caption not allowed']; }
    else { $p = $id('post'); $s['posts'][$p] = $b + ['_id' => $p, 'status' => empty($b['publishNow']) ? 'scheduled' : 'published']; $r = ['post' => $s['posts'][$p]]; if (strpos($b['content'], 'LOST') !== false) { $code = 502; $r = []; } }
}
elseif (preg_match('#^/v1/posts/(\w+)$#', $u, $q)) { if ($m === 'DELETE') unset($s['posts'][$q[1]]); else $r = ['post' => $s['posts'][$q[1]] ?? null]; }
elseif (strpos($u, '/messages') !== false) $r = ['model' => 'mock', 'content' => [['type' => 'text', 'text' => 'منشور جاهز']], 'usage' => ['input_tokens' => 10, 'output_tokens' => 10]];
ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($s)); fclose($fh);
http_response_code($code); header('Content-Type: application/json'); echo json_encode($r);
