<?php
// خدمة رسائل وتعليقات وواتساب وهمية (php -S): تنفّذ الطلب ثم ترد 504، أو ترفض، أو تتأخر. تُضبط من msgs_safe.php عبر /ctl
if (PHP_SAPI !== 'cli-server') exit;
$fh = fopen(getenv('MOCK_MSGS'), 'c+'); flock($fh, LOCK_EX);
$s = (json_decode((string)stream_get_contents($fh), true) ?: []) + ['msgs' => [], 'cm' => [], 'wf' => [], 'bc' => [], 'en' => [], 'fail' => [], 'hide' => 0, 'slow' => 0, 'gslow' => 0, 'unread' => [], 'many' => 6, 'gets' => [], 'log' => [], 'n' => 0];
$m = $_SERVER['REQUEST_METHOD']; $u = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)); $b = json_decode((string)file_get_contents('php://input'), true) ?: []; $code = 200; $r = []; $slow = 0;
$iso = gmdate('Y-m-d\TH:i:s.000\Z');
// كل طلب كتابة يأخذ خطأه من القائمة: 504 نُفّذ وضاع الرد، none504 لم يُنفّذ، 422 رُفض
$do = function (string $what, callable $f) use (&$s, &$code, &$r, &$slow) {
    $x = $s['fail'] ? array_shift($s['fail']) : ''; $s['log'][] = [$what, $x, (string)($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '')]; $slow = (int)$s['slow'];
    if ($x === '422') { $code = 422; $r = ['error' => 'rejected']; return; }
    if ($x !== 'none504') $r = $f();
    if ($x === '504' || $x === 'none504') { $code = 504; $r = []; }
};
$accs = [['_id' => 'acc_fb1', 'platform' => 'facebook', 'displayName' => 'FB one'], ['_id' => 'acc_wa1', 'platform' => 'whatsapp', 'displayName' => 'WA one']];
if ($m === 'GET' && $u !== '/ctl') { $s['gets'][] = $u . (isset($_GET['includeSandbox']) ? '?sandbox' : ''); $slow = (int)$s['gslow']; }
if ($u === '/ctl') { $s = $b + $s; $r = $s; }
elseif (preg_match('#^/v1/inbox/conversations/(\w+)/read$#', $u, $q)) { $s['unread'] = array_values(array_diff($s['unread'], [$q[1]])); $s['log'][] = ['read ' . $q[1], '', '']; $slow = (int)$s['gslow']; }
elseif (preg_match('#^/v1/inbox/(conversations/\w+/)?labels$#', $u)) $r = ['labels' => [['id' => '7', 'name' => 'LABEL7']]];
elseif ($u === '/v1/phone-numbers') $r = ['numbers' => [['_id' => 'num1', 'phoneNumber' => '+14155550100', 'status' => 'active', 'smsCapable' => true, 'smsSendApproved' => true, 'capabilities' => ['sms' => true, 'voice' => true], 'features' => ['sms', 'voice'], 'pstnVoiceEnabled' => true] + ($s['voice'] ?? [])]];
elseif ($u === '/v1/phone-numbers/num1/voice') { $s['voice'] = ['pstnForwardTo' => $b['forwardTo'] ?? '', 'voicemailEnabled' => !empty($b['voicemailEnabled']), 'voicemailGreeting' => $b['voicemailGreeting'] ?? '']; $r = ['ok' => true]; }
elseif ($u === '/v1/calls/call1') $r = ['call' => $c1 = ['_id' => 'call1', 'from' => '+14155550100', 'to' => '+966501110003', 'direction' => 'outbound', 'status' => 'completed', 'startedAt' => $iso, 'durationSeconds' => 20, 'profileId' => 'prof1', 'transcript' => [['speaker' => 'a', 'text' => 'ZZ hello']]]] + $c1;
elseif ($u === '/v1/sms/opt-outs') { if (!empty($s['optErr'])) $code = (int)$s['optErr']; else $r = ['optOuts' => $s['opts'] ?? []]; }
elseif ($u === '/v1/sms/messages') { $s['log'][] = ['sms ' . ($b['to'] ?? ''), '', '']; $r = ['id' => 'sm1']; }
elseif (!empty($s['an']) && (strpos($u, '/v1/analytics') === 0 || $u === '/v1/accounts/follower-stats')) { // أرقام ثابتة: 12 منشورًا، وحسابان
    $day = function (int $i) { return gmdate('Y-m-d', time() - $i * 86400); };
    if ($s['an'] === 'err') { $code = 500; $r = ['error' => 'boom secret detail']; }
    elseif ($u === '/v1/analytics') { $o = []; for ($i = 0; $i < 12; $i++) { $pl = $i < 3 ? 'instagram' : 'facebook'; $dd = $i < 3 ? $i * 2 + 1 : ($i < 8 ? 7 : 15); $o[] = ['_id' => "anp$i", 'content' => 'ZZ ' . $i, 'platform' => $pl, 'publishedAt' => $day($dd) . 'T10:00:00Z', 'mediaType' => 'image', 'analytics' => ['impressions' => 1000 + $i, 'reach' => 900, 'likes' => 10 + $i, 'comments' => 1, 'shares' => 1, 'clicks' => 2, 'engagementRate' => 1.2], 'platforms' => [['platform' => $pl, 'accountId' => 'acc_fb1', 'platformPostId' => "pp$i"]]]; } $r = ['posts' => $o, 'pagination' => ['total' => 12, 'pages' => 1]]; }
    elseif ($u === '/v1/analytics/daily-metrics' && $s['an'] === 2) { $x = strtotime((string)($_GET['toDate'] ?? '')) > time() - 10 * 86400 ? 900 : 1500; $r = ['dailyData' => [['date' => $_GET['fromDate'] ?? '', 'postCount' => 3, 'metrics' => ['impressions' => $x, 'reach' => 500, 'likes' => 9]]], 'platformBreakdown' => [['platform' => 'facebook', 'impressions' => $x - 400, 'postCount' => 2], ['platform' => 'instagram', 'impressions' => 400, 'postCount' => 1]]]; } // فترتان بأرقام مختلفة
    elseif ($u === '/v1/analytics/best-time') $r = ['slots' => [['day_of_week' => 1, 'hour' => 9, 'avg_engagement' => 10, 'post_count' => 4], ['day_of_week' => 3, 'hour' => 12, 'avg_engagement' => 20, 'post_count' => 5]]];
    elseif ($u === '/v1/accounts/follower-stats') { $pt = []; for ($i = 12; $i >= 0; $i--) $pt[] = ['date' => $day($i), 'followers' => 1000 + (12 - $i) - ($i === 0 ? 1 : 0)]; $r = ['accounts' => [['_id' => 'acc_fb1', 'platform' => 'facebook', 'currentFollowers' => 1011, 'growth' => 11]], 'stats' => ['acc_fb1' => $pt]]; }
}
elseif ($u === '/v1/profiles') $r = ['profiles' => [['_id' => 'prof1', 'name' => 'P', 'isDefault' => true]]];
elseif ($u === '/v1/accounts' && ($_GET['profileId'] ?? '') === 'prof2') $r = ['accounts' => [['_id' => 'acc_z', 'platform' => 'facebook', 'username' => 'z', 'isActive' => true, 'profileId' => 'prof2']]]; // شركة ثانية بالمفتاح نفسه
elseif (in_array($u, ['/v1/inbox/conversations', '/v1/inbox/comments'], true) && ($_GET['profileId'] ?? '') === 'prof2') $r = ['data' => []];
elseif ($u === '/v1/posts' && $m === 'POST') $do('post', function () use (&$s, $b, $iso) { $s['posts'][] = $x = ['_id' => 'p' . ++$s['n'], 'content' => $b['content'] ?? '', 'status' => 'published', 'createdAt' => $iso, 'platforms' => $b['platforms'] ?? []]; return ['post' => $x]; });
elseif ($u === '/v1/posts' && !empty($s['xoff'])) $r = ['posts' => ($_GET['source'] ?? '') === 'external' ? [] : [['_id' => 'zx1', 'content' => 'X POST ONE', 'status' => 'published', 'platforms' => [['platform' => 'twitter', 'accountId' => ['_id' => 'acc_x1'], 'platformPostId' => '1900000000000000001', 'publishedAt' => gmdate('c', time() - 600)]]], ['_id' => 'zx2', 'content' => 'OTHER ACCOUNT', 'platforms' => [['platform' => 'twitter', 'accountId' => 'acc_zz', 'platformPostId' => '1900000000000000002']]]]];
elseif ($u === '/v1/posts') $r = ['posts' => array_reverse($s['posts'] ?? [])];
elseif (preg_match('#^/v1/posts/(\w+)$#', $u, $q9) && in_array($m, ['GET', 'PUT'], true)) { $r = []; $code9 = 404; foreach (($s['posts'] ?? []) as $i9 => $x9) if (($x9['_id'] ?? '') === $q9[1]) { $code9 = 200; if ($m === 'PUT') { $s['log'][] = 'put'; $s['posts'][$i9] = $x9 = $b + $x9; } $r = ['post' => $x9]; } if ($code9 !== 200) http_response_code(404); }
elseif ($u === '/v1/accounts' && ($_GET['platform'] ?? '') === 'googlebusiness') $r = ['accounts' => [['_id' => 'acc_gb1', 'platform' => 'googlebusiness', 'displayName' => 'GB', 'isActive' => true, 'profileId' => 'prof1']]];
elseif (preg_match('#^/v1/accounts/acc_gb1/gmb-([a-z-]+)$#', $u, $q)) { // فرع Google واحد يُقرأ ويُكتب في الحالة
    $g = &$s['gmb']; $k = ['services' => 'services', 'food-menus' => 'menus', 'attributes' => 'attributes', 'place-actions' => 'placeActionLinks'][$q[1]] ?? '';
    if ($q[1] === 'locations') $r = ['locations' => array_merge([['id' => 'l1', 'name' => 'Branch']], isset($g['d2']) ? [['id' => 'l2', 'name' => 'Second']] : []), 'selectedLocationId' => 'l1'];
    elseif ($q[1] === 'location-details' && ($_GET['locationId'] ?? '') === 'l2') { if ($m === 'GET') $r = $g['d2']; else { foreach ($b as $x => $v) if ($x !== 'updateMask') $g['d2'][$x] = $v; $r = $g['d2']; } }
    elseif ($q[1] === 'location-details') { if ($m === 'GET') $r = $g['d'] ?? []; else { foreach ($b as $x => $v) if ($x !== 'updateMask') $g['d'][$x] = is_array($v) && $x === 'profile' ? $v + ($g['d'][$x] ?? []) : $v; $r = $g['d']; $slow = 0; $s['log'][] = ['gmb d', '', '']; } }
    elseif ($k === '') $r = [];
    elseif ($m === 'GET') $r = [$k => $g[$k] ?? []];
    elseif ($m === 'PUT') { $g[$k] = $b[$k === 'services' ? 'serviceItems' : $k] ?? []; $s['log'][] = ['gmb ' . $k, '', '']; }
    elseif ($m === 'PATCH' && $k === 'placeActionLinks') { foreach ($g[$k] as &$x) if ($x['name'] === $b['name']) $x['uri'] = $b['uri']; unset($x); }
    unset($g);
}
elseif ($u === '/v1/accounts' && !empty($s['xoff'])) $r = ['accounts' => array_values(array_filter(array_map(function ($a) { return $a + ['username' => $a['_id'], 'isActive' => true, 'profileId' => 'prof1']; }, array_merge($accs, [['_id' => 'acc_x1', 'platform' => 'twitter']])), function ($a) { return empty($_GET['platform']) || $a['platform'] === $_GET['platform']; }))];
elseif ($u === '/v1/accounts' && ($_GET['profileId'] ?? '') !== 'prof1' && !empty($s['p2'])) $r = ['accounts' => [['_id' => 'acc_p2', 'platform' => 'facebook', 'username' => 'p2', 'isActive' => true, 'profileId' => 'prof2']]];
elseif ($u === '/v1/accounts') $r = ['accounts' => array_values(array_filter(array_map(function ($a) { return $a + ['username' => $a['_id'], 'isActive' => true, 'profileId' => 'prof1']; }, $accs), function ($a) { return empty($_GET['platform']) || $a['platform'] === $_GET['platform']; }))];
elseif ($u === '/v1/inbox/conversations' && !empty($s['convs'])) { $of = (int)($_GET['cursor'] ?? 0); $lm = (int)($_GET['limit'] ?? 30); $s['log'][] = ['list ' . $lm, '', '']; $r = ['data' => array_map(function ($i) use ($iso, $s) { return ['unreadCount' => in_array("conv$i", $s['unread'], true) ? 2 : 0, 'id' => "conv$i", 'accountId' => !empty($s['accs']) ? $s['accs'][$i % count($s['accs'])] : 'acc_fb1', 'platform' => 'facebook', 'participantName' => "Person $i", 'lastMessage' => 'hi', 'lastMessageAt' => $iso]; }, range($of + 1, min($s['convs'], $of + $lm))), 'pagination' => ['hasMore' => $of + $lm < $s['convs'], 'nextCursor' => (string)($of + $lm)]]; }
elseif ($u === '/v1/inbox/conversations') $r = ['data' => array_map(function ($i) use ($iso, $s) { return ['unreadCount' => in_array("conv$i", $s['unread'], true) ? 2 : 0, 'id' => "conv$i", 'accountId' => 'acc_fb1', 'platform' => 'facebook', 'participantName' => "Person $i", 'lastMessage' => 'hi', 'lastMessageAt' => $iso]; }, range(1, 8)), 'pagination' => ['hasMore' => false]];
elseif (preg_match('#^/v1/inbox/conversations/(\w+)/(messages|accept)$#', $u, $q)) {
    if ($m === 'GET' && !empty($s['long'])) { // محادثة طويلة: الترتيب المطلوب يسري على الصفحات كلها، والافتراضي من الأقدم كالخدمة الحقيقية
        $all = array_map(function ($i) use ($s) { return ['id' => "lg$i", 'direction' => $i % 2 ? 'incoming' : 'outgoing', 'message' => "long $i", 'createdAt' => gmdate('c', strtotime('today') - 3 * 86400 + 600 * $i)]; }, range(1, (int)$s['long']));
        $ord = ($_GET['sortOrder'] ?? 'asc') === 'desc' ? 'desc' : 'asc'; if ($ord === 'desc') $all = array_reverse($all); $of = (int)substr($_GET['cursor'] ?? 'c0', 1);
        $r = ['sortOrderApplied' => $ord, 'messages' => array_slice($all, $of, 100), 'pagination' => ['hasMore' => $of + 100 < count($all), 'nextCursor' => $of + 100 < count($all) ? 'c' . ($of + 100) : null]];
    }
    elseif ($m === 'GET') { $l = $s['msgs'][$q[1]] ?? []; if ($s['hide']) $l = []; $r = ['messages' => array_merge([['id' => 'in1', 'direction' => 'incoming', 'message' => 'hi', 'createdAt' => gmdate('c', time() - 600)]], $l)]; }
    else $do($q[2] . ' ' . $q[1], function () use (&$s, $q, $b, $iso) { $s['msgs'][$q[1]][] = $x = ['id' => 'm' . ++$s['n'], 'direction' => 'outgoing', 'message' => $b['message'] ?? '', 'createdAt' => $iso]; return ['data' => $x]; });
} elseif (preg_match('#^/v1/inbox/conversations/(\w+)$#', $u, $q)) $r = ['data' => ['id' => $q[1], 'accountId' => $q[1] === 'convwa' ? 'acc_wa1' : 'acc_fb1', 'platform' => $q[1] === 'convwa' ? 'whatsapp' : 'facebook']];
elseif (preg_match('#^/v1/inbox/comments/(\w+)/([^/]+)/like$#', $u, $q)) { // LinkedIn: تفاعل واحد، ولا يُستبدل قبل إزالته
    $k = rawurldecode($q[2]); $s['likes'] = $s['likes'] ?? []; $s['log'][] = ['like ' . $m . ' ' . $k . ' ' . ($b['reactionType'] ?? '') . ($_GET['accountId'] ?? ($b['accountId'] ?? '')), '', ''];
    if (!empty($s['lkerr'])) { $code = 400; $r = ['error' => 'instagram_likes_require_facebook_login']; }
    elseif ($m === 'DELETE') { unset($s['likes'][$k]); $r = ['liked' => false]; }
    elseif (isset($s['likes'][$k]) && isset($b['reactionType']) && $s['likes'][$k] !== $b['reactionType']) { $code = 409; $r = ['error' => 'invalid_resource_state']; }
    else { $s['likes'][$k] = $b['reactionType'] ?? 'LIKE'; $r = ['liked' => true]; }
}
elseif (preg_match('#^/v1/inbox/comments/(\w+)/(\w+)/private-reply$#', $u, $q)) $do('private ' . $q[2], function () use (&$s, $q, $b) { $s['msgs']['pr_' . $q[2]][] = ['message' => $b['message']]; return ['ok' => true]; });
elseif (strpos($u, '/v1/inbox/') === 0 && ($_GET['accountId'] ?? '') === 'acc_far') { $code = 404; $r = ['error' => 'Account not found or disconnected']; }
elseif (preg_match('#^/v1/inbox/comments/(\w+)$#', $u, $q)) {
    if ($m === 'GET') { $r = ['comments' => []]; $of = (int)($_GET['cursor'] ?? 0); for ($i = $of + 1; $i <= min($s['many'], $of + 100); $i++) $r['comments'][] = ['id' => "cm$i", 'message' => "text $i", 'createdTime' => gmdate('c', time() - 900), 'from' => ['name' => "Person $i"], 'replies' => $s['hide'] ? [] : ($s['cm']["cm$i"] ?? [])]; $r['pagination'] = ['hasMore' => $of + 100 < $s['many'], 'cursor' => (string)($of + 100)]; }
    else $do('comment ' . ($b['commentId'] ?? ''), function () use (&$s, $b, $iso) { $s['cm'][$b['commentId'] ?? ''][] = ['id' => 'r' . ++$s['n'], 'message' => $b['message'], 'createdTime' => $iso, 'from' => ['name' => 'Page', 'isOwner' => true]]; return ['ok' => true]; });
} elseif ($u === '/v1/inbox/comments' && !empty($s['xoff'])) $r = ['data' => ($_GET['platform'] ?? '') === 'twitter' ? [] : [['id' => 'fbpost1', 'accountId' => 'acc_fb1', 'platform' => 'facebook', 'content' => 'Spring offer', 'commentCount' => 4, 'createdTime' => gmdate('c', time() - 9000)]], 'meta' => ['failedAccounts' => [['accountId' => 'acc_x1', 'platform' => 'twitter', 'code' => 'X_INBOX_NOT_ENABLED', 'error' => 'off']]], 'pagination' => ['hasMore' => false]];
elseif ($u === '/v1/inbox/comments') $r = ['data' => [['id' => 'fbpost1', 'accountId' => 'acc_fb1', 'platform' => 'facebook', 'platformPostId' => '777_1', 'content' => 'Spring offer', 'commentCount' => $s['many']]], 'pagination' => ['hasMore' => false]];
elseif ($u === '/v1/workflows') {
    if ($m === 'GET') { $w = $s['hide'] ? [] : array_values(array_filter($s['wf'], function ($x) { return empty($_GET['status']) || $x['status'] === $_GET['status']; })); $sk = (int)($_GET['skip'] ?? 0); $r = ['workflows' => array_map(function ($x) { unset($x['nodes']); return $x; }, array_slice($w, $sk, (int)($_GET['limit'] ?? 50))), 'pagination' => ['total' => count($w), 'hasMore' => $sk + (int)($_GET['limit'] ?? 50) < count($w)]]; }
    else $do('workflow', function () use (&$s, $b) { $id = 'wf' . ++$s['n']; $s['wf'][$id] = ['_id' => $id, 'name' => $b['name'], 'accountId' => $b['accountId'] ?? 'acc_fb1', 'status' => 'draft', 'nodes' => $b['nodes'] ?? [], 'body' => json_encode($b, JSON_UNESCAPED_UNICODE)]; return ['workflow' => $s['wf'][$id]]; });
} elseif (preg_match('#^/v1/workflows/(\w+)/(activate|pause)$#', $u, $q)) $do('wf ' . $q[2], function () use (&$s, $q) { $s['wf'][$q[1]]['status'] = $q[2] === 'pause' ? 'paused' : 'active'; return ['workflow' => $s['wf'][$q[1]]]; });
elseif (preg_match('#^/v1/workflows/(\w+)$#', $u, $q)) $r = ['workflow' => $s['wf'][$q[1]] ?? []];
elseif ($u === '/v1/contacts' && !empty($s['cts'])) { // قائمة كبيرة بصفحات وبحث بالاسم
    $l = ($_GET['isSubscribed'] ?? '') === 'false' ? [] : range(1, (int)$s['cts']); if (($sq = strtolower($_GET['search'] ?? '')) !== '') $l = array_values(array_filter($l, function ($i) use ($sq) { return strpos("p $i", $sq) !== false; }));
    $sk = (int)($_GET['skip'] ?? 0); $lm = (int)($_GET['limit'] ?? 50);
    $r = ['contacts' => array_map(function ($i) { return ['_id' => 'contact' . $i, 'name' => "P $i", 'phone' => '9665' . sprintf('%08d', $i), 'platformIdentifier' => '9665' . sprintf('%08d', $i), 'isSubscribed' => true, 'tags' => $i % 2 ? ['odd'] : []]; }, array_slice($l, $sk, $lm)), 'filters' => ['tags' => ['odd']], 'pagination' => ['hasMore' => $sk + $lm < count($l), 'total' => count($l)]];
}
elseif ($u === '/v1/contacts') $r = ['contacts' => ($_GET['isSubscribed'] ?? '') === 'false' ? [] : array_map(function ($i) { return ['_id' => 'contact' . $i, 'name' => "P $i", 'phone' => '96650000000' . $i, 'isSubscribed' => true, 'updatedAt' => gmdate('c', time() - 9e5)]; }, range(1, 3)), 'pagination' => ['hasMore' => false, 'total' => 3]];
elseif ($u === '/v1/whatsapp/templates') $r = ['templates' => [['name' => 'tpl', 'language' => 'ar', 'status' => 'APPROVED']]];
elseif ($u === '/v1/broadcasts' && $m === 'GET' && !empty($s['bcl'])) { // أول 70 حملة لرقم آخر
    $sk = (int)($_GET['skip'] ?? 0); $l = range(1, (int)$s['bcl']); $r = ['broadcasts' => array_map(function ($i) { return ['id' => 'bl' . $i, 'name' => "Camp $i", 'status' => 'completed', 'accountId' => $i <= 70 ? 'acc_wa2' : 'acc_wa1', 'profileId' => 'prof1']; }, array_slice($l, $sk, 50)), 'pagination' => ['hasMore' => $sk + 50 < count($l), 'total' => count($l)]];
}
elseif (preg_match('#^/v1/broadcasts/(\w+)(?:/(\w+))?$#', $u, $q)) {
    $id = $q[1]; $o = $q[2] ?? '';
    if (!isset($s['bc'][$id])) $code = 404;
    elseif ($o === 'recipients') $r = ['recipients' => array_map(function ($i) use ($s, $id) { return ['_id' => "rec$i", 'contactId' => 'contact' . $i, 'platformIdentifier' => '96650000000' . $i, 'status' => $s['bc'][$id]['out'] ?? 'pending']; }, range(1, 3)), 'pagination' => ['hasMore' => false, 'total' => 3]];
    elseif ($m === 'DELETE') $do('bc delete ' . $id, function () use (&$s, $id) { unset($s['bc'][$id]); return ['ok' => true]; });
    elseif ($m === 'POST') $do('bc ' . $o . ' ' . $id, function () use (&$s, $id) { $s['bc'][$id]['status'] = 'sending'; return ['ok' => true]; });
    else $r = ['broadcast' => $s['bc'][$id]];
} elseif (preg_match('#^/v1/sequences/(\w+)(?:/(\w+))?$#', $u, $q)) {
    $o = $q[2] ?? '';
    if ($o === 'enrollments' && !empty($s['ens'])) { // [العدد]: المضاعف 10 أكمل، والمضاعف 7 خرج
        $l = array_values(array_filter(array_map(function ($i) { return ['_id' => 'e' . $i, 'contactId' => 'contact' . $i, 'contactName' => "P $i", 'platformIdentifier' => '9665' . sprintf('%08d', $i), 'status' => $i % 10 ? ($i % 7 ? 'active' : 'exited') : 'completed', 'stepsSent' => $i % 10 ? 1 : 2]; }, range(1, (int)$s['ens'])), function ($x) { return empty($_GET['status']) || $x['status'] === $_GET['status']; }));
        $sk = (int)($_GET['skip'] ?? 0); $lm = (int)($_GET['limit'] ?? 50); $r = ['enrollments' => array_slice($l, $sk, $lm), 'pagination' => ['hasMore' => $sk + $lm < count($l), 'total' => count($l)]];
    }
    elseif ($o === 'enrollments') $r = ['enrollments' => array_map(function ($c) { return ['_id' => 'en_' . $c, 'contactId' => $c]; }, $s['en']), 'pagination' => ['hasMore' => false, 'total' => count($s['en'])]];
    elseif ($o === 'enroll') $do('enroll', function () use (&$s, $b) { $s['en'] = array_merge($s['en'], $b['contactIds']); return ['enrolled' => empty($s['deny']) ? count($b['contactIds']) : 0]; });
    else $r = ['sequence' => ['_id' => $q[1], 'name' => 'Seq', 'status' => 'active', 'accountId' => 'acc_wa1', 'profileId' => 'prof1', 'totalEnrolled' => (int)($s['ens'] ?? 0), 'steps' => empty($s['ens']) ? [] : [['delayMinutes' => 0, 'template' => ['name' => 'tpl', 'language' => 'ar']], ['delayMinutes' => 60, 'template' => ['name' => 'tpl', 'language' => 'ar']]]]];
}
ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($s)); fclose($fh);
if ($slow) usleep($slow * 1000); // نُفّذ الطلب وتأخر رده: يصل الطلب الثاني وهو معلّق
http_response_code($code); header('Content-Type: application/json'); echo json_encode($r ?: new stdClass());
