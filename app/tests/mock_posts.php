<?php
// خدمة نشر وهمية تتعطل عمدًا (php -S): تنشئ المنشور ثم ترد 504، أو تخفيه عن القائمة، أو ترفض. تُضبط من posts_safe.php عبر /ctl
if (PHP_SAPI !== 'cli-server') exit;
$fh = fopen(getenv('MOCK_POSTS'), 'c+'); flock($fh, LOCK_EX);
$s = (json_decode((string)stream_get_contents($fh), true) ?: []) + ['posts' => [], 'queues' => [], 'n' => 0, 'fail' => [], 'hide' => 0, 'log' => []];
$m = $_SERVER['REQUEST_METHOD']; $u = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH); $b = json_decode((string)file_get_contents('php://input'), true) ?: []; $code = 200; $r = [];
$key = substr((string)($_SERVER['HTTP_AUTHORIZATION'] ?? ''), 7); $k2 = $key === 'k2';
$acc = $k2 ? [['_id' => 'acc_x2', 'platform' => 'twitter', 'displayName' => 'X two']] : [['_id' => 'acc_fb1', 'platform' => 'facebook', 'displayName' => 'FB one'], ['_id' => 'acc_ig1', 'platform' => 'instagram', 'displayName' => 'IG one'], ['_id' => 'acc_tt1', 'platform' => 'tiktok', 'displayName' => 'TT one']];
if (!empty($s['ads']) && !$k2) $acc[] = ['_id' => 'acc_ma1', 'platform' => 'metaads', 'displayName' => 'Meta ads'];
if (!empty($s['wa']) && !$k2) $acc[] = ['_id' => 'acc_wa1', 'platform' => 'whatsapp', 'displayName' => 'WA one']; // خدمة لا تصفّي حسابات المراسلة
if (!empty($s['accx']) && !$k2) $acc = array_merge($s['accx'], $acc); // حسابات إضافية لصفحة الحسابات
if ($m === 'DELETE' && preg_match('#^/v1/accounts/(mx\w+)$#', $u, $q)) $s['accx'] = array_values(array_filter($s['accx'] ?? [], function ($a) use ($q) { return $a['_id'] !== $q[1]; }));
if ($u === '/v1/accounts' && !empty($s['accslow'])) usleep((int)$s['accslow'] * 1000);
if ($u === '/ctl') { $s = $b + $s; $r = $s; }
elseif ($u === '/v1/accounts/mxtt/tracking-tags') $r = ['tags' => [['id' => '99999', 'name' => 'ZZ px']]];
elseif (!empty($s['ads400']) && strpos($u, '/v1/ads') === 0) { $code = 400; $r = ['error' => 'boom']; }
elseif (!empty($s['ads']) && strpos($u, '/v1/ads/') === 0) { // حملات وجماهير وهمية: cut = لكل كتابة 'do504' (تُنفَّذ ثم تنقطع) أو 'no504' أو رقم خطأ
    $A = &$s['ads']; $f = ''; if ($m !== 'GET') { $zzz = (int)($A['slow'] ?? 0); if (!empty($A['cut'])) $f = (string)array_shift($A['cut']); $s['log'][] = "$m $u $f"; } $do = $f === '' || $f === 'do504'; if ($f !== '') { $code = in_array($f, ['do504', 'no504'], true) ? 504 : (int)$f; $r = ['error' => 'mock ' . $f]; }
    $tree = function (array $c) { return ['platformCampaignId' => $c['id'], 'campaignName' => $c['name'], 'platform' => 'facebook', 'platformAdAccountId' => 'act_1', 'currency' => 'USD', 'status' => $c['status'], 'budgetLevel' => 'campaign', 'campaignBudget' => ['amount' => $c['b'], 'type' => 'daily'], 'metrics' => ['spend' => 1, 'impressions' => 5], 'adSets' => [['platformAdSetId' => 's' . $c['id'], 'adSetName' => 'ZZ set', 'status' => 'active', 'ads' => [['_id' => 'a' . $c['id'], 'name' => 'ZZ ad', 'status' => 'active', 'metrics' => []]]]]]; };
    if ($u === '/v1/ads/targeting/reach-estimate') $r = ['available' => true, 'lower' => 5, 'upper' => 9];
    elseif ($u === '/v1/ads/accounts') $r = ['accounts' => [['id' => 'act_1', 'name' => 'ZZ act', 'currency' => 'USD', 'selectable' => true] + (empty($A['tz']) ? [] : ['timezoneName' => $A['tz']]), ...($A['more'] ?? [])]];
    elseif ($m === 'POST' && ($u === '/v1/ads/campaigns' || $u === '/v1/ads/create')) { // المفتاح نفسه يعيد النتيجة الأولى ولا ينشئ ثانية، كما يفعل المزوّد
        $ik = (string)($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''); $A['tries'][] = ['u' => $u, 'k' => $ik, 'b' => $b]; $old = $ik !== '' ? ($A['keys'][$ik] ?? null) : null;
        if ($do) { $id = $old ?? (count($A['made'] ?? []) + 1); if ($old === null) { $A['made'][] = ['u' => $u, 'b' => $b]; if ($ik !== '') $A['keys'][$ik] = $id; } if ($f === '') $r = $u === '/v1/ads/campaigns' ? ['platformCampaignId' => "pc$id"] : ['platformAdSetId' => "ps$id", 'ad' => ['id' => "pa$id"]]; }
    }
    elseif ($u === '/v1/ads/campaigns') $r = ['campaigns' => array_values(array_map($tree, array_filter($A['camps'], function ($c) { return empty($_GET['status']) || $c['status'] === $_GET['status']; }))), 'pagination' => ['pages' => 1]];
    elseif ($u === '/v1/ads/tree') $r = ['campaigns' => isset($A['camps'][$_GET['campaignId'] ?? '']) && !(!empty($A['camps'][$_GET['campaignId']]['old']) && strtotime((string)($_GET['fromDate'] ?? '')) > time() - 80 * 86400) ? [$tree($A['camps'][$_GET['campaignId']]) + (empty($A['daily']) ? [] : ['daily' => array_map(function ($i) { return ['date' => gmdate('Y-m-d', time() - (6 - $i) * 86400), 'spend' => 1 + $i, 'impressions' => 100 * ($i + 1), 'clicks' => 3 + $i]; }, range(0, 6))])] : []];
    elseif (preg_match('#^/v1/ads/campaigns/(\w+)(/status)?$#', $u, $q)) { if ($do) { if (isset($b['status'])) $A['camps'][$q[1]]['status'] = $b['status']; if (isset($b['budget'])) $A['camps'][$q[1]]['b'] = $b['budget']['amount']; if ($f === '') $r = ['ok' => true]; } }
    elseif ($u === '/v1/ads/boost') { if ($do) $A['boosts'][] = $b; if ($f === '') $r = ['ad' => ['platformCampaignId' => 'c1', 'platform' => 'facebook']]; }
    elseif ($u === '/v1/ads/audiences' && $m === 'GET') $r = ['audiences' => array_values($A['auds'])];
    elseif ($u === '/v1/ads/audiences') { if ($do) { $id = 'aud' . (count($A['auds']) + 1 + (int)($A['n'] ?? 0)); $A['auds'][$id] = ['id' => $id, 'name' => $b['name'], 'type' => $b['type'], 'status' => 'ready']; if ($f === '') $r = ['audience' => $A['auds'][$id]]; } }
    elseif (preg_match('#^/v1/ads/audiences/(\w+)(/users)?$#', $u, $q)) { if ($do) { if (empty($q[2])) { unset($A['auds'][$q[1]]); $A['n'] = ($A['n'] ?? 0) + 1; } else $A['sent'] = ($A['sent'] ?? 0) + count($b['users'] ?? []); if ($f === '') $r = ['ok' => true]; } }
    unset($A);
}
elseif ($u === '/v1/ads/leads') $r = ['leads' => $s['leads'] ?? [], 'pagination' => ['hasMore' => false]];
elseif (!empty($s['camps']) && $u === '/v1/ads/campaigns') $r = ['campaigns' => $s['camps'], 'pagination' => ['pages' => 1]];
elseif ($u === '/v1/profiles') $r = ['profiles' => [['_id' => $k2 ? 'prof2' : 'prof1', 'name' => 'P', 'isDefault' => true]]];
elseif ($u === '/v1/accounts') $r = ['accounts' => array_map(function ($a) use ($k2) { return $a + ['username' => $a['_id'], 'isActive' => true, 'profileId' => $k2 ? 'prof2' : 'prof1']; }, $acc)];
elseif (strpos($u, '/validate') !== false) $r = $s['bad'] ?? null ? ['valid' => false, 'errors' => $s['bad']] : ['valid' => true];
elseif (strpos($u, '/pinterest-boards') !== false) $r = ['boards' => $s['boards'] ?? []];
elseif (!empty($s['iso']) && strpos($u, '/v1/posts/') === 0 && isset($s['posts'][$pq = explode('/', $u)[3]]) && $s['posts'][$pq]['_key'] !== $key) { $code = 404; $r = ['error' => 'Post not found']; } // كل مفتاح لا يرى إلا منشوراته، ولا يقبل حسابات غيره
elseif (!empty($s['iso']) && in_array($m, ['POST', 'PUT'], true) && preg_match('#^/v1/posts(/\w+)?$#', $u) && array_diff(array_map(function ($p) { return $p['accountId']; }, $b['platforms'] ?? []), array_column($acc, '_id'))) { $code = 403; $r = ['error' => 'One or more accounts do not belong to this user']; }
elseif (!empty($s['iso']) && $u === '/v1/posts' && $m === 'GET') { $l = array_values(array_filter($s['posts'], function ($p) use ($key) { return $p['_key'] === $key && (empty($_GET['status']) || $p['status'] === $_GET['status']) && (empty($_GET['externalId']) || ($p['externalId'] ?? '') === $_GET['externalId']); })); $r = ['posts' => (int)($_GET['page'] ?? 1) > 1 ? [] : $l, 'pagination' => ['total' => count($l), 'pages' => 1]]; }
elseif ($u === '/v1/posts' && $m === 'GET') {
    $l = array_values(array_filter($s['posts'], function ($p) use ($key) { return $p['_key'] === $key && (empty($_GET['status']) || $p['status'] === $_GET['status']); }));
    if ($s['hide'] > 0) { $s['hide']--; $l = array_values(array_filter($l, function ($p) { return empty($p['_late']); })); }
    $r = ['posts' => (int)($_GET['page'] ?? 1) > 1 ? [] : array_reverse($l), 'total' => count($l)];
    if (!empty($s['pg'])) { $l = array_reverse($l); $li = (int)($_GET['limit'] ?? 10); $r = ['posts' => array_slice($l, ((int)($_GET['page'] ?? 1) - 1) * $li, $li), 'pagination' => ['total' => count($l), 'pages' => (int)ceil(count($l) / $li)]]; $s['seen'][] = ($_GET['status'] ?? '') . '/' . $li; } // صفحات حقيقية عند الطلب
} elseif ($u === '/v1/posts') {
    $f = $s['fail'] ? array_shift($s['fail']) : ''; $s['log'][] = 'POST ' . $f; // لكل طلب إنشاء خطأ من القائمة
    if ($f === '422') { $code = 422; $r = ['error' => 'rejected']; }
    elseif ($f === 'none504') $code = 504;
    elseif ($f !== 'empty') {
        $p = 'post' . str_pad((string)++$s['n'], 6, '0', STR_PAD_LEFT); $at = $b['scheduledFor'] ?? null;
        if ($at) $at = (new DateTime($at, new DateTimeZone($b['timezone'] ?? 'UTC')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.000\Z');
        $s['posts'][$p] = ['_id' => $p, '_key' => $key, '_late' => $f === '504', 'profileId' => $k2 ? 'prof2' : 'prof1', 'createdAt' => gmdate('Y-m-d\TH:i:s.000\Z'), 'scheduledFor' => $at, 'status' => !empty($b['isDraft']) ? 'draft' : (!empty($b['publishNow']) ? ($s['pnow'] ?? 'published') : 'scheduled')] + $b;
        $r = ['post' => $s['posts'][$p]]; if ($f === '504') { $code = 504; $r = []; }
    }
} elseif (preg_match('#^/v1/posts/(\w+)$#', $u, $q)) {
    $id = $q[1]; if ($m !== 'GET') $s['log'][] = $m . ' ' . $id;
    if (!isset($s['posts'][$id])) $code = 404;
    elseif ($m === 'DELETE') unset($s['posts'][$id]);
    elseif ($m === 'GET') $r = ['post' => $s['posts'][$id]];
    elseif ($m === 'PUT' && ($s['busy'] ?? 0) > 0) { $s['busy']--; $code = 429; $r = ['error' => 'rate limited']; } // زحمة مؤقتة
    elseif (($s['put'] ?? '') !== '') { $code = (int)$s['put']; $r = ['error' => 'rejected']; }
    else { if (!empty($b['queuedFromProfile']) && empty($b['scheduledFor']) && empty($s['qstuck'])) $b['scheduledFor'] = gmdate('Y-m-d\TH:00:00.000\Z', time() + 86400 * (20 + count(array_filter($s['posts'], function ($x) use ($b) { return ($x['queueId'] ?? '') === ($b['queueId'] ?? '-'); })))); elseif (!empty($s['qstuck'])) unset($b['queueId']); // الخدمة تختار أقرب موعد فارغ
        if (!empty($b['scheduledFor'])) $b['scheduledFor'] = (new DateTime($b['scheduledFor'], new DateTimeZone($b['timezone'] ?? 'UTC')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.000\Z'); $s['posts'][$id] = $b + $s['posts'][$id]; $r = ['post' => $s['posts'][$id]]; }
} elseif ($u === '/v1/media/presign') $r = ['uploadUrl' => 'http://' . $_SERVER['HTTP_HOST'] . '/up/x', 'publicUrl' => 'https://media.example.com/' . basename((string)($b['filename'] ?? 'f'))]; // رفع ملف من الجهاز
elseif ($u === '/v1/queue/preview') { $r = ['slots' => array_map(function ($i) { return gmdate('Y-m-d\TH:00:00.000\Z', time() + $i * 86400); }, range(1, 5))]; $s['pvn'] = ($s['pvn'] ?? 0) + 1; }
elseif ($u === '/v1/queue/slots') {
    if ($m === 'GET') $r = ['queues' => array_values($s['queues'])];
    elseif ($m === 'DELETE') { $s['log'][] = 'DELETE queue'; unset($s['queues'][$_GET['queueId'] ?? $b['queueId'] ?? '']); }
    else { $s['log'][] = $m . ' queue'; $s['qkey'] = $key; $id = $b['queueId'] ?? 'queue' . (isset($s['queues']['queue1']) ? count($s['queues']) + 1 : 1); if (!empty($b['setAsDefault'])) { foreach ($s['queues'] as &$q0) $q0['isDefault'] = false; unset($q0); $b['isDefault'] = true; } $s['queues'][$id] = array_diff_key($b, ['setAsDefault' => 1, 'queueId' => 1, 'reshuffleExisting' => 1]) + ($s['queues'][$id] ?? ['_id' => $id]); $r = ['queue' => $s['queues'][$id]]; }
}
if (!empty($s['adslow']) && strpos($u, '/v1/ads/') === 0) $zzz = (int)$s['adslow'];
ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($s)); fclose($fh);
if (!empty($zzz)) usleep($zzz * 1000);
http_response_code($code); header('Content-Type: application/json'); echo json_encode($r ?: new stdClass());
