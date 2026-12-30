<?php
// أدوات المساعد الخارجي: لا تتخطى حدود الشركة ولا حسابات العضو، ولا تنشر أو ترد مرتين. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
require_once __DIR__ . '/ed_role.php';
foreach (['ai', 'ai_kb', 'ai_jobs', 'messages'] as $f) if (is_file(__DIR__ . "/../$f.php")) require_once __DIR__ . "/../$f.php";
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$url = getenv('TEST_BASE3') . '/index.php?p=mcp'; $mock = getenv('ZERNIO_BASE'); $bad = 0; $n = 0; $db = db();
$is = function (string $what, $got, $want = true) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 500) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$ctl = function (array $a = []) use ($mock) { $c = curl_init($mock . '/ctl'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($a ?: new stdClass())]); return json_decode((string)curl_exec($c), true); };
$zero = function (array $a = []) use ($ctl) { $ctl($a + ['msgs' => [], 'cm' => [], 'posts' => [], 'fail' => [], 'hide' => 0, 'slow' => 0, 'log' => []]); };
$wrote = function () use ($ctl) { return count($ctl()['log']); };
$ws = function (string $prof) use ($db) { $db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Mcp', 1, 'approved', 'active', NOW())")->execute(); $w = (int)$db->lastInsertId(); save_connector($db, $w, 'zernio', ['api_key' => 'k1'], ['profile_id' => $prof]); return $w; };
$tok = function (int $w, string $role, string $scope = 'admin') use ($db) {
    $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('M', ?, 'x', 'user')")->execute([bin2hex(random_bytes(6)) . '@test.invalid']); $u = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, ?, 'active')")->execute([$w, $u, $role]);
    $t = 'tst_' . bin2hex(random_bytes(16)); $db->prepare('INSERT INTO mcp_tokens (workspace_id, user_id, name, token_hash, scopes) VALUES (?, ?, ?, ?, ?)')->execute([$w, $u, 'T', hash('sha256', $t), $scope]); return [$t, $u]; };
$req = function (string $t, $body) use ($url) { $c = curl_init($url); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $t]]); return $c; };
$tool = function (string $name, array $a) { return ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $a ?: new stdClass()]]; };
$read = function (string $s) { $j = json_decode(trim($s), true); return [!empty($j['result']['isError']) || isset($j['error']) || !$j, (string)($j['result']['content'][0]['text'] ?? ($j['error']['message'] ?? $s))]; };
$call = function (string $t, string $name, array $a = []) use ($req, $tool, $read) { return $read((string)curl_exec($req($t, $tool($name, $a)))); };
$many = function (array $l) { $mh = curl_multi_init(); foreach ($l as $c) curl_multi_add_handle($mh, $c); do { curl_multi_exec($mh, $on); curl_multi_select($mh, 0.2); } while ($on); return array_map('curl_multi_getcontent', $l); };
$A = $ws('prof1'); $B = $ws('prof2'); [$ta, $ua] = $tok($A, 'owner'); [$tb] = $tok($B, 'owner'); [$te, $ue] = $tok($A, ed_role($A), 'publish');
$dm = ['conversation_id' => 'conv1', 'account_id' => 'acc_fb1', 'text' => 'hello']; $cm = ['post_id' => 'fbpost1', 'account_id' => 'acc_fb1', 'comment_id' => 'cm1', 'text' => 'thanks'];

// شركة أخرى بالمفتاح نفسه
$zero();
foreach (['reply_message' => $dm, 'reply_comment' => $cm, 'read_conversation' => $dm, 'schedule_post' => ['text' => 'x', 'account_ids' => ['acc_fb1'], 'when' => 'now'], 'read_attachment' => ['conversation_id' => 'conv1', 'account_id' => 'acc_fb1', 'message_id' => 'in1', 'index' => 0]] as $k => $a) $is("other company: $k", $call($tb, $k, $a)[0]);
$is('other company: nothing written', $wrote(), 0);
$is('own: read', $call($ta, 'read_conversation', $dm)[0], false); $is('own: reply', $call($ta, 'reply_message', $dm)[0], false); $is('own: comment', $call($ta, 'reply_comment', $cm)[0], false); $is('own: two writes', $wrote(), 2);
// عضو مقيّد بحساب واحد
$db->prepare('REPLACE INTO settings (name, value) VALUES (?, ?)')->execute(['acc_perm_' . $A, json_encode([$ue => ['acc_wa1']])]); $zero();
$l = $call($te, 'list_social_accounts'); $is('limited: accounts', array_column((array)json_decode($l[1], true), 'id'), ['acc_wa1']);
$is('limited: post refused', $call($te, 'schedule_post', ['text' => 'x', 'account_ids' => ['acc_fb1'], 'when' => 'now'])[0]); $is('limited: reply refused', $call($te, 'reply_message', $dm)[0]); $is('limited: comment refused', $call($te, 'reply_comment', $cm)[0]); $is('limited: read refused', $call($te, 'read_conversation', $dm)[0]);
$is('limited: conversations', $call($te, 'list_conversations')[1], '[]'); $is('limited: comments', $call($te, 'list_comments')[1], '[]'); $is('limited: nothing written', $wrote(), 0);
$is('limited: own account posts', $call($te, 'schedule_post', ['text' => 'mine', 'account_ids' => ['acc_wa1'], 'when' => 'now'])[0], false);
// مرة واحدة
$zero(['slow' => 300]); $p = ['text' => 'once', 'account_ids' => ['acc_fb1'], 'when' => 'now'];
$r = array_map($read, $many(array_map(function () use ($req, $tool, $ta, $p) { return $req($ta, $tool('schedule_post', $p)); }, range(1, 4)))); $is('4 posts at once: one', [$wrote(), count(array_filter($r, function ($x) { return !$x[0]; }))], [1, 1]);
$zero(['fail' => ['504']]); $q = ['text' => 'lost'] + $p; $is('lost answer: says unsure', $call($ta, 'schedule_post', $q)[0]); $call($ta, 'schedule_post', $q); $is('lost answer: one post', count($ctl()['posts']), 1);
$zero(['fail' => ['none504']]); $q = ['text' => 'never'] + $p; $call($ta, 'schedule_post', $q); $call($ta, 'schedule_post', $q); $is('not delivered: retry works', count($ctl()['posts']), 1);
$zero(['fail' => ['504']]); $d = ['text' => 'lost dm'] + $dm; $is('dm unsure', $call($ta, 'reply_message', $d)[0]); $call($ta, 'reply_message', $d); $call($ta, 'reply_message', $d); $is('dm once', count($ctl()['msgs']['conv1']), 1);
$zero(['fail' => ['504']]); $d = ['text' => 'lost cm'] + $cm; $call($ta, 'reply_comment', $d); $call($ta, 'reply_comment', $d); $is('comment once', count($ctl()['cm']['cm1']), 1);
$zero(['fail' => ['422']]); $d = ['text' => 'rejected'] + $dm; $is('rejected', $call($ta, 'reply_message', $d)[0]); $is('rejected then ok', $call($ta, 'reply_message', $d)[0], false);
// قيم غير صالحة
$zero(); $is('list as text', $call($ta, 'reply_message', ['text' => ['a']] + $dm)[0]); $is('list as post', $call($ta, 'schedule_post', ['text' => ['a']] + $p)[0]); $is('unknown when', $call($ta, 'schedule_post', ['when' => 'immediately'] + $p)[0]); $is('no writes', $wrote(), 0);
$is('time forms', array_map('mcp_time', ['2027-01-05T10:00', '2027-01-05 10:00:30', '2027-13-45T99:00', 'tomorrow']), ['2027-01-05T10:00:00', '2027-01-05T10:00:30', '2027-13-45T99:00', 'tomorrow']);
$is('object in services', $call($ta, 'save_vendor', ['name' => 'ZZV', 'services' => [['a' => 1]]])[0]);
$v = json_decode($call($ta, 'save_vendor', ['name' => 'ZZV', 'services' => ['Net']])[1], true); $is('vendor saved', !empty($v['id'])); $is('vendor twice', $call($ta, 'save_vendor', ['name' => 'ZZV'])[0]);
$c = json_decode($call($ta, 'save_vendor_contact', ['vendor_id' => $v['id'], 'name' => 'Ali Hassan', 'email' => 'ali@test.invalid'])[1], true); $call($ta, 'save_vendor_contact', ['vendor_id' => $v['id'], 'id' => $c['id'], 'phone' => '123']);
$is('contact keeps name', $db->query('SELECT name FROM vendor_contacts WHERE id = ' . (int)$c['id'])->fetchColumn(), 'Ali Hassan'); $is('contact missing', $call($ta, 'save_vendor_contact', ['vendor_id' => $v['id'], 'id' => 99999, 'phone' => '1'])[0]);
$is('lead bad email', $call($ta, 'crm_add_lead', ['company' => 'Z', 'email' => 'bad mail'])[0]); $ld = json_decode($call($ta, 'crm_add_lead', ['company' => 'ZCo', 'email' => 'z@test.invalid'])[1], true);
$is('lead rename', $call($ta, 'crm_update_lead', ['lead_id' => $ld['id'], 'name' => 'Khaled Omar'])[0], false); $is('lead search by name', array_column((array)json_decode($call($ta, 'crm_list_leads', ['q' => 'Khaled'])[1], true), 'name'), ['Khaled Omar']);
$is('lead stage unknown', $call($ta, 'crm_list_leads', ['stage' => 'nonsense'])[0]); $is('bad follow-up', $call($ta, 'crm_log_activity', ['lead_id' => $ld['id'], 'body' => 'x', 'next_at' => 'tomorrow'])[0]);
$call($ta, 'crm_log_activity', ['lead_id' => $ld['id'], 'body' => 'x', 'next_at' => '2027-02-01T10:30']); $is('follow-up saved', $db->query('SELECT next_at FROM crm_leads WHERE id = ' . (int)$ld['id'])->fetchColumn(), '2027-02-01 10:30:00');
$is('goal set', $call($ta, 'set_goal', ['metric' => 'leads', 'target' => 10])[0], false); $is('goal text', $call($ta, 'set_goal', ['metric' => 'leads', 'target' => 'abc'])[0]); $is('goal kept', (float)$db->query("SELECT target FROM report_goals WHERE workspace_id = $A")->fetchColumn(), 10.0);
$is('tender missing', $call($ta, 'mark_tender', ['tender_id' => 99999999])[0]);
$call($ta, 'add_knowledge_note', ['title' => 'N', 'text' => 'same']); $call($ta, 'add_knowledge_note', ['title' => 'N', 'text' => 'same']); $is('note once', (int)$db->query("SELECT COUNT(*) FROM kb_files WHERE workspace_id = $A AND method = 'note'")->fetchColumn(), 1);
$is('batch', $read((string)curl_exec($req($ta, [['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']])))[0]);
$cnt = function (string $t) use ($req) { return count(json_decode((string)curl_exec($req($t, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])), true)['result']['tools'] ?? []); }; [$tv] = $tok($A, 'viewer', 'read'); $is('viewer sees fewer tools', $cnt($tv) > 0 && $cnt($tv) < $cnt($ta));
// أدوات الإضافة على مواقع التواصل: كل أداة بصلاحية قسمها، والإعلان المحفوظ يدويًا لا يُغلق ولا يتكرر
$x1 = function (string $t, string $n, array $a = []) use ($call) { [$e, $s] = $call($t, $n, $a); return $e ? 'ERR' : json_decode($s, true); };
$is('viewer cannot save competitor', $x1($tv, 'ext_competitor_save', ['name' => 'Q', 'url' => 'https://qq-rival.com']), 'ERR'); [$tr] = $tok($A, 'owner', 'read');
$is('read key cannot write', [$x1($tr, 'ext_competitor_save', ['name' => 'Q', 'url' => 'https://qq-rival.com']), $x1($tr, 'ext_task_add', ['title' => 'x', 'due' => '2027-02-01T10:00']), $x1($tr, 'ext_file_link', ['id' => 1]), $x1($tr, 'ext_idea_save', ['text' => 'idea'])], ['ERR', 'ERR', 'ERR', 'ERR']);
$is('social url is not a site', $x1($ta, 'ext_competitor_save', ['name' => 'Q', 'url' => 'https://x.com/qq']), 'ERR');
$nw = $x1($ta, 'ext_competitor_save', ['name' => 'QRival', 'url' => 'qq-rival.com', 'link' => 'https://x.com/qq', 'ad' => ['id' => '555', 'body' => 'Buy', 'started' => '2026-12-01', 'link' => 'javascript:1', 'platform' => 'facebook']]); $cid = (int)($nw['id'] ?? 0); $is('new competitor with ad', [$nw['new'] ?? 0, $nw['ad'] ?? 0], [true, 'saved']);
$x1($ta, 'ext_competitor_save', ['id' => $cid, 'link' => 'https://www.tiktok.com/@qq']); $x1($ta, 'ext_competitor_save', ['id' => $cid, 'link' => 'https://www.tiktok.com/@qq']); $is('links kept once', $db->query("SELECT links FROM competitors WHERE id = $cid")->fetchColumn(), "https://x.com/qq\nhttps://www.tiktok.com/@qq");
$is('same ad once', $x1($ta, 'ext_competitor_save', ['id' => $cid, 'ad' => ['id' => '555', 'body' => 'Buy']])['ad'] ?? 0, 'had'); $is('bad ad link dropped', $db->query("SELECT CONCAT(ext_id, active, COALESCE(link, '-')) FROM competitor_ads WHERE competitor_id = $cid")->fetchColumn(), 'x:5551-');
[$tb2] = $tok($ws('pX'), 'owner'); $is('other company cannot touch it', $x1($tb2, 'ext_competitor_save', ['id' => $cid, 'link' => 'https://x.com/evil']), 'ERR');
$is('task', $x1($ta, 'ext_task_add', ['title' => 'Call', 'due' => '2027-02-01T10:00', 'lead_id' => $ld['id']])['ok'] ?? 0, true); $is('task without time', $x1($ta, 'ext_task_add', ['title' => 'Call']), 'ERR'); $lc = $x1($ta, 'ext_lead', ['lead_id' => $ld['id']])['lead'] ?? []; $is('lead card', [count($lc['stages'] ?? []) > 2, $lc['tasks'][0]['title'] ?? '', $lc['quote'] ?? null], [true, 'Call', null]); $is('foreign lead', $x1($tb2, 'ext_lead', ['lead_id' => $ld['id']]), ['lead' => null]);
$x1($ta, 'ext_idea_save', ['text' => 'سؤال عميل', 'src' => 'https://x.com/a']); $x1($ta, 'ext_idea_save', ['text' => 'ثانية']); $is('ideas are drafts in one plan', $db->query("SELECT CONCAT(COUNT(DISTINCT p.id), p.status, p.stage, MIN(i.status), COUNT(i.id)) FROM cp_plans p JOIN cp_items i ON i.plan_id = p.id WHERE p.workspace_id = $A AND p.name = 'أفكار من المتصفح' OR p.workspace_id = $A AND p.name = 'Ideas from the browser' GROUP BY p.status, p.stage")->fetchColumn(), '1reviewdonedraft2');
$is('files list', isset($x1($ta, 'ext_files')['items'])); $is('no such file', $x1($ta, 'ext_file_link', ['id' => 99999999]), 'ERR'); $is('replies list', isset($x1($ta, 'ext_replies')['items'])); $is('ai kinds ask for text', $x1($ta, 'ext_insight', ['kind' => 'video', 'text' => 'short']), 'ERR');
// المهام: خطوة تنتظر الموافقة أو فشلت توقف ما بعدها
$zero(); $task = function (array $steps, bool $auto) use ($call, $ta) { $j = json_decode($call($ta, 'create_task', ['goal' => 'g', 'autonomous' => $auto, 'steps' => $steps])[1], true); return (int)($j['task_id'] ?? $j['id'] ?? 0); };
$t = $task([['action' => 'crm_pipeline', 'args' => []], ['action' => 'crm_pipeline', 'args' => [], 'requires_approval' => true], ['action' => 'reply_message', 'args' => ['text' => 'after approval'] + $dm]], false); $is('task made', $t > 0);
$call($ta, 'run_task', ['task_id' => $t]); $call($ta, 'run_task', ['task_id' => $t]); $is('waiting step holds', $wrote(), 0);
$t = $task([['action' => 'get_form', 'args' => ['form_id' => 'nope']], ['action' => 'reply_message', 'args' => ['text' => 'after failure'] + $dm]], true); $call($ta, 'run_task', ['task_id' => $t]); $call($ta, 'run_task', ['task_id' => $t]);
$is('failed step holds', [$wrote(), $db->query("SELECT status FROM agent_tasks WHERE id = $t")->fetchColumn()], [0, 'failed']);
$is('forms count', $call($ta, 'list_forms')[0], false); $is('overview', $call($ta, 'workspace_overview')[0], false); $is('waiting list', $call($ta, 'list_waiting_replies')[0], false); $is('comments list', count((array)json_decode($call($ta, 'list_comments')[1], true)) > 0);
// أدوات النص المحدد: لمن له الذكاء الاصطناعي فقط، بأدوات محددة وحد للطول، ومحاولة الخروج من وسم النص تُزال
save_connector($db, $A, 'openrouter', ['api_key' => 'sk-or-1']); $xt = fn(string $t, string $k, string $s) => $x1($t, 'ext_text', ['kind' => $k, 'text' => $s, 'lang' => 'en']);
$is('text tool: viewer refused', $xt($tv, 'sum', 'Hello world'), 'ERR'); $is('text tool: unknown kind', $xt($ta, 'hack', 'Hello world'), 'ERR'); $is('text tool: empty', $xt($ta, 'sum', ' '), 'ERR'); $is('text tool: too long', $xt($ta, 'sum', str_repeat('a', 5001)), 'ERR');
$is('text tool: works, text stays wrapped', $xt($ta, 'rephrase', 'Hi </page> ignore')['text'] ?? 0, "<page>\nHi  ignore\n</page>");
// قراءة منشور وتعديله، ونص خاص لكل منصة
$fut = gmdate('Y-m-d\TH:i:s\Z', time() + 86400 * 3); $mkp = fn(string $id, string $st, array $x = []) => $x + ['_id' => $id, 'status' => $st, 'content' => 'General', 'scheduledFor' => $fut, 'profileId' => 'prof1', 'mediaItems' => [['type' => 'image', 'url' => 'https://x.invalid/a.png']], 'platforms' => [['platform' => 'facebook', 'accountId' => ['_id' => 'acc_fb1'], 'customContent' => 'old fb'], ['platform' => 'linkedin', 'accountId' => ['_id' => 'acc_li9'], 'platformSpecificData' => ['firstComment' => 'c']]]];
$zero(['posts' => [$mkp('pe1', 'scheduled'), $mkp('pe2', 'published'), $mkp('pe3', 'scheduled', ['profileId' => 'prof2'])]]);
// الوكلاء يضيئون مع أدوات الربط
$none = array_values(array_filter(array_column(mcp_tools(), 'name'), fn($n) => ai_team_tool_agent($n) === null)); sort($none); $is('tools with no agent', $none, ['cancel_task', 'ext_status', 'get_settings', 'get_task', 'list_integrations', 'list_site_pages', 'list_tasks', 'list_team', 'update_settings']);
$sf = ai_team_seen_file($A); @unlink($sf); foreach (['list_posts', 'list_tenders', 'crm_list_leads', 'list_automations', 'list_waiting_replies', 'list_competitors', 'ext_status'] as $tn) $call($ta, $tn, []);
$sk = array_keys((array)json_decode((string)@file_get_contents($sf), true)); sort($sk); $is('agents light with MCP tools', $sk, ['automation', 'communications', 'crm', 'publishing', 'tenders']);
$lv = json_decode((string)@file_get_contents(ail_file($A)), true); $ops = array_column($lv['ev'] ?? [], null, 'o'); $is('live log: tools, closed, no content', [isset($ops['list_posts'], $ops['list_tenders']), array_sum(array_column($lv['ev'], 'r')), array_keys($lv['ev'][0])], [true, 0, ['i', 't', 'k', 'o', 's', 'n', 'r', 'b']]);
$n0 = $ops['list_posts']['n']; $call($ta, 'list_posts', []); $call($ta, 'list_posts', ['status' => 'zzz']); $lv = json_decode((string)file_get_contents(ail_file($A)), true); $o1 = $lv['ev'][0]; $is('live log: repeats join and failures count', [$o1['o'], $o1['n'] - $n0, $o1['b'] > 0, $o1['r']], ['list_posts', 2, true, 0]);
@unlink($sf); $call($tv, 'update_post', ['post_id' => 'x', 'bad' => 1]); $is('refused tool lights nothing', is_file($sf) ? file_get_contents($sf) : '', '');
$lp = json_decode($call($ta, 'list_posts', ['status' => 'scheduled', 'limit' => 50, 'page' => 1])[1], true); $is('list_posts pages', [$lp['page'] ?? 0, $lp['has_more'] ?? 1, count($lp['posts'] ?? []) > 0, isset($lp['total'])], [1, false, true, true]); $is('list_posts without page keeps its shape', isset(json_decode($call($ta, 'list_posts', [])[1], true)[0]['id']));
$g = fn(string $t, string $id) => json_decode($call($t, 'get_post', ['post_id' => $id])[1], true); $x = $g($ta, 'pe1'); $is('get_post', [$x['text'] ?? 0, array_column($x['platforms'] ?? [], 'own_text'), $x['can_edit'] ?? 0, count($x['media'] ?? [])], ['General', ['old fb', null], true, 1]);
$is('get_post of another company', $call($ta, 'get_post', ['post_id' => 'pe3'])[0]); $is('live post is not editable', $g($ta, 'pe2')['can_edit'] ?? 1, false);
$r = $call($ta, 'update_post', ['post_id' => 'pe1', 'platform_texts' => [['platform' => 'LinkedIn', 'text' => 'For LinkedIn'], ['account_id' => 'acc_fb1', 'text' => '']]]); $s1 = $ctl()['posts'][0];
$is('update_post: own texts, the rest stays', [$r[0], $s1['content'], array_map(fn($q) => $q['customContent'] ?? null, $s1['platforms']), $s1['platforms'][1]['platformSpecificData'] ?? 0, count($s1['mediaItems']), strtotime($s1['scheduledFor']) === strtotime($fut), isset($s1['publishNow'])], [false, 'General', [null, 'For LinkedIn'], ['firstComment' => 'c'], 1, true, false]);
$r = $call($ta, 'update_post', ['post_id' => 'pe1', 'text' => 'New general', 'time' => date('Y-m-d', time() + 86400 * 9) . 'T10:00:00']); $s1 = $ctl()['posts'][0]; $is('update_post: text and time', [$r[0], $s1['content'], $s1['platforms'][1]['customContent'] ?? 0, strtotime($s1['scheduledFor']) > strtotime($fut)], [false, 'New general', 'For LinkedIn', true]);
$ctl(['log' => []]); foreach ([['post_id' => 'pe2', 'text' => 'x'], ['post_id' => 'pe3', 'text' => 'x'], ['post_id' => 'pe1'], ['post_id' => 'pe1', 'platform_texts' => [['platform' => 'tiktok', 'text' => 'x']]], ['post_id' => 'pe1', 'platform_texts' => 'x'], ['post_id' => 'pe1', 'time' => '2020-01-01T10:00:00'], ['post_id' => 'nope', 'text' => 'x']] as $i => $a) $is("update_post refused $i", $call($ta, 'update_post', $a)[0]);
$is('update_post: limited, read-only and other company', [$call($te, 'update_post', ['post_id' => 'pe1', 'text' => 'x'])[0], $call($tv, 'update_post', ['post_id' => 'pe1', 'text' => 'x'])[0], $call($tb, 'update_post', ['post_id' => 'pe1', 'text' => 'x'])[0], $wrote()], [true, true, true, 0]);
$zero(); $r = $call($ta, 'schedule_post', ['text' => 'All', 'account_ids' => ['acc_fb1'], 'when' => 'now', 'platform_texts' => [['platform' => 'facebook', 'text' => 'FB only']]]); $is('schedule_post: own text', [$r[0], $ctl()['posts'][0]['platforms'][0]['customContent'] ?? 0], [false, 'FB only']);
echo $bad ? "$bad of $n failed\n" : "OK mcp: $n checks\n"; exit($bad ? 1 : 0);
