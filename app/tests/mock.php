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
elseif (strpos($u, '/messages') !== false && ($b['tools'][0]['type'] ?? '') === 'web_search_20250305') { $s['web'] = ($s['web'] ?? 0) + 1; $s['webq'] = (string)($b['system'] ?? '') . "\n" . (string)($b['messages'][0]['content'] ?? '') . '|' . ($b['tools'][0]['max_uses'] ?? ''); $q9 = json_encode($b, JSON_UNESCAPED_UNICODE); $res = ['type' => 'web_search_tool_result', 'tool_use_id' => 'x', 'content' => [['type' => 'web_search_result', 'url' => 'https://en.wikipedia.org/wiki/Zz', 'title' => 'Zz - Wikipedia', 'encrypted_content' => 'e']]]; $use = ['input_tokens' => 1000, 'output_tokens' => 100, 'server_tool_use' => ['web_search_requests' => 1]];
    if (strpos($q9, 'ZZNONE') !== false) $r = ['model' => 'mock', 'stop_reason' => 'end_turn', 'content' => [$res, ['type' => 'text', 'text' => 'NONE']], 'usage' => $use];
    elseif (count($b['messages']) === 1) $r = ['model' => 'mock', 'stop_reason' => 'pause_turn', 'content' => [['type' => 'text', 'text' => "I'll search."], ['type' => 'server_tool_use', 'id' => 'x', 'name' => 'web_search', 'input' => ['query' => 'zz']], $res], 'usage' => $use];
    else $r = ['model' => 'mock', 'stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => '**Ui One** makes storage. '], ['type' => 'text', 'text' => "Founded: 1998\nPartners: Zz Gulf\nThird: x", 'citations' => [['type' => 'web_search_result_location', 'url' => 'https://news.example.com/a', 'title' => 'News A'], ['type' => 'web_search_result_location', 'url' => 'javascript:1', 'title' => 'bad']]]], 'usage' => $use]; }
elseif (strpos($u, '/messages') !== false && strpos(json_encode($b), 'ZZMAX') !== false && (int)($b['max_tokens'] ?? 0) > 4096) { $code = 400; $r = ['error' => ['message' => 'max_tokens: ' . $b['max_tokens'] . ' > 4096']]; }
elseif ($u === '/openrouter/models') $r = ['data' => [['id' => 'mock/m', 'name' => 'Mock', 'context_length' => 64000, 'pricing' => ['prompt' => 0.0000001, 'completion' => 0.0000001], 'architecture' => ['input_modalities' => ['text'], 'output_modalities' => ['text']]]]];
elseif (strpos($u, '/openrouter/chat/completions') !== false && strpos((string)json_encode($b['messages'] ?? []), 'You are a writing tool') !== false) { $r = ['model' => 'mock', 'choices' => [['message' => ['role' => 'assistant', 'content' => json_encode(['text' => (string)end($b['messages'])['content']])], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 5]]; }
elseif (strpos($u, '/openrouter/chat/completions') !== false) { $x = (int)($b['max_tokens'] ?? $b['max_completion_tokens'] ?? 0); if ($x > 2000) { $code = 402; $r = ['error' => ['message' => 'requires more credits', 'code' => 402]]; } else $r = ['model' => 'mock', 'choices' => [['message' => ['role' => 'assistant', 'content' => 'نص من OpenRouter'], 'finish_reason' => 'stop']], 'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 5]]; }
elseif (preg_match('#/openrouter/videos/(vd\w+)/content$#', $u, $q)) { $s['vt'] = ($s['vt'] ?? 0) + 1; if ($s['vt'] === 1) $code = 502; else { $code = 200; $s['vok'] = 1; } }
elseif (preg_match('#/openrouter/videos/(vd\w+)$#', $u, $q)) $r = ['status' => 'completed', 'usage' => ['cost' => 1.5], 'unsigned_urls' => [$q[1] === 'vdbad1' ? 'https://cdn.example.com/x.mp4' : 'https://openrouter.ai/api/v1/videos/' . $q[1] . '/content']];
elseif (strpos($u, '/messages') !== false && preg_match('/ZZTOOL (\w+) (\{[^}]*\})/', stripslashes(json_encode(end($b['messages']), JSON_UNESCAPED_UNICODE)), $q)) $r = ['model' => 'mock', 'content' => [['type' => 'text', 'text' => '{"tool":"' . $q[1] . '","args":' . $q[2] . '}']], 'usage' => ['input_tokens' => 5, 'output_tokens' => 5]];
elseif (strpos($u, '/messages') !== false && strpos($raw = json_encode($b, JSON_UNESCAPED_UNICODE), 'ZZ') !== false) { if (!empty($b['stream'])) { ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($s)); fclose($fh); header('Content-Type: text/event-stream'); $ev = function ($d) { echo 'data: ' . json_encode($d) . "\n\n"; @ob_flush(); flush(); }; $ev(['type' => 'message_start', 'message' => ['model' => 'mock', 'usage' => ['input_tokens' => 5]]]); foreach (['a', 'b', 'c', 'd', 'e'] as $w) { $ev(['type' => 'content_block_delta', 'delta' => ['text' => $w]]); if (strpos($raw, 'ZZSLOW') !== false) usleep(400000); } $ev(['type' => 'message_delta', 'delta' => ['stop_reason' => strpos($raw, 'ZZCUT') !== false ? 'max_tokens' : 'end_turn'], 'usage' => ['output_tokens' => 5]]); exit; } if (strpos($raw, 'ZZSLOW') !== false) sleep(2); $s['ai'] = ($s['ai'] ?? 0) + 1; $r = ['model' => 'mock', 'content' => [['type' => 'text', 'text' => 'منشور جاهز']], 'stop_reason' => strpos($raw, 'ZZCUT') !== false ? 'max_tokens' : 'end_turn', 'usage' => ['input_tokens' => 10, 'output_tokens' => 10]]; }
elseif (strpos($u, '/messages') !== false) $r = ['model' => 'mock', 'content' => [['type' => 'text', 'text' => 'منشور جاهز']], 'usage' => ['input_tokens' => 10, 'output_tokens' => 10]];
ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($s)); fclose($fh);
http_response_code($code); header('Content-Type: application/json'); echo json_encode($r);
