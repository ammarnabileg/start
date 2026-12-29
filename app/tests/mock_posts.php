<?php
// خدمة نشر وهمية تتعطل عمدًا (php -S): تنشئ المنشور ثم ترد 504، أو تخفيه عن القائمة، أو ترفض. تُضبط من posts_safe.php عبر /ctl
if (PHP_SAPI !== 'cli-server') exit;
$fh = fopen(getenv('MOCK_POSTS'), 'c+'); flock($fh, LOCK_EX);
$s = (json_decode((string)stream_get_contents($fh), true) ?: []) + ['posts' => [], 'queues' => [], 'n' => 0, 'fail' => [], 'hide' => 0, 'log' => []];
$m = $_SERVER['REQUEST_METHOD']; $u = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH); $b = json_decode((string)file_get_contents('php://input'), true) ?: []; $code = 200; $r = [];
$key = substr((string)($_SERVER['HTTP_AUTHORIZATION'] ?? ''), 7); $k2 = $key === 'k2';
$acc = $k2 ? [['_id' => 'acc_x2', 'platform' => 'twitter', 'displayName' => 'X two']] : [['_id' => 'acc_fb1', 'platform' => 'facebook', 'displayName' => 'FB one'], ['_id' => 'acc_ig1', 'platform' => 'instagram', 'displayName' => 'IG one'], ['_id' => 'acc_tt1', 'platform' => 'tiktok', 'displayName' => 'TT one']];
if (!empty($s['wa']) && !$k2) $acc[] = ['_id' => 'acc_wa1', 'platform' => 'whatsapp', 'displayName' => 'WA one']; // خدمة لا تصفّي حسابات المراسلة
if ($u === '/ctl') { $s = $b + $s; $r = $s; }
elseif (!empty($s['ads400']) && strpos($u, '/v1/ads') === 0) { $code = 400; $r = ['error' => 'boom']; }
elseif ($u === '/v1/ads/leads') $r = ['leads' => $s['leads'] ?? [], 'pagination' => ['hasMore' => false]];
elseif (!empty($s['camps']) && $u === '/v1/ads/campaigns') $r = ['campaigns' => $s['camps'], 'pagination' => ['pages' => 1]];
elseif ($u === '/v1/profiles') $r = ['profiles' => [['_id' => $k2 ? 'prof2' : 'prof1', 'name' => 'P', 'isDefault' => true]]];
elseif ($u === '/v1/accounts') $r = ['accounts' => array_map(function ($a) use ($k2) { return $a + ['username' => $a['_id'], 'isActive' => true, 'profileId' => $k2 ? 'prof2' : 'prof1']; }, $acc)];
elseif (strpos($u, '/validate') !== false) $r = ['valid' => true];
elseif ($u === '/v1/posts' && $m === 'GET') {
    $l = array_values(array_filter($s['posts'], function ($p) use ($key) { return $p['_key'] === $key && (empty($_GET['status']) || $p['status'] === $_GET['status']); }));
    if ($s['hide'] > 0) { $s['hide']--; $l = array_values(array_filter($l, function ($p) { return empty($p['_late']); })); }
    $r = ['posts' => (int)($_GET['page'] ?? 1) > 1 ? [] : array_reverse($l), 'total' => count($l)];
} elseif ($u === '/v1/posts') {
    $f = $s['fail'] ? array_shift($s['fail']) : ''; $s['log'][] = 'POST ' . $f; // لكل طلب إنشاء خطأ من القائمة
    if ($f === '422') { $code = 422; $r = ['error' => 'rejected']; }
    elseif ($f === 'none504') $code = 504;
    elseif ($f !== 'empty') {
        $p = 'post' . str_pad((string)++$s['n'], 6, '0', STR_PAD_LEFT); $at = $b['scheduledFor'] ?? null;
        if ($at) $at = (new DateTime($at, new DateTimeZone($b['timezone'] ?? 'UTC')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.000\Z');
        $s['posts'][$p] = ['_id' => $p, '_key' => $key, '_late' => $f === '504', 'profileId' => $k2 ? 'prof2' : 'prof1', 'createdAt' => gmdate('Y-m-d\TH:i:s.000\Z'), 'scheduledFor' => $at, 'status' => !empty($b['isDraft']) ? 'draft' : (!empty($b['publishNow']) ? 'published' : 'scheduled')] + $b;
        $r = ['post' => $s['posts'][$p]]; if ($f === '504') { $code = 504; $r = []; }
    }
} elseif (preg_match('#^/v1/posts/(\w+)$#', $u, $q)) {
    $id = $q[1]; if ($m !== 'GET') $s['log'][] = $m . ' ' . $id;
    if (!isset($s['posts'][$id])) $code = 404;
    elseif ($m === 'DELETE') unset($s['posts'][$id]);
    elseif ($m === 'GET') $r = ['post' => $s['posts'][$id]];
    elseif (($s['put'] ?? '') !== '') { $code = (int)$s['put']; $r = ['error' => 'rejected']; }
    else { if (!empty($b['scheduledFor'])) $b['scheduledFor'] = (new DateTime($b['scheduledFor'], new DateTimeZone($b['timezone'] ?? 'UTC')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.000\Z'); $s['posts'][$id] = $b + $s['posts'][$id]; $r = ['post' => $s['posts'][$id]]; }
} elseif ($u === '/v1/queue/slots') {
    if ($m === 'GET') $r = ['queues' => array_values($s['queues'])];
    else { $s['log'][] = $m . ' queue'; $id = $b['queueId'] ?? 'queue1'; $s['queues'][$id] = array_diff_key($b, ['queueId' => 1, 'reshuffleExisting' => 1]) + ($s['queues'][$id] ?? ['_id' => $id]); $r = ['queue' => $s['queues'][$id]]; }
}
ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($s)); fclose($fh);
http_response_code($code); header('Content-Type: application/json'); echo json_encode($r ?: new stdClass());
