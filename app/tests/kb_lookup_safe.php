<?php
/** الرجوع إلى قاعدة المعرفة: الخريطة والقراءة بالأقسام، لكل المساعدات */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (['ai', 'connectors', 'ai_jobs'] as $q) require_once __DIR__ . "/../$q.php";
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$bad = 0; $n = 0; $is = function (string $w, $g, $x) use (&$bad, &$n) { $n++; if ($g !== $x) { $bad++; echo "FAIL $w: " . json_encode($g, JSON_UNESCAPED_UNICODE) . "\n"; } };
$db = db(); $db->exec("INSERT INTO workspaces (name, created_by, approval_status, sub_status) VALUES ('Kb', 1, 'approved', 'active')"); $wid = (int)$db->lastInsertId();
$db->exec("INSERT INTO users (name, email, password_hash, role) VALUES ('K', 'kb" . $wid . "@test.invalid', 'x', 'user')"); $uid = (int)$db->lastInsertId(); $db->exec("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES ($wid, $uid, 'owner', 'active')");
$_SESSION['uid'] = $uid; $GLOBALS['__ws_override'] = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch();
$wid = (int)ws('id'); $old = kb_get($wid);
kb_save($wid, 'services', ['rows' => [['name' => 'Alpha cabling', 'price' => '120'], ['name' => 'Beta support', 'price' => '77']]]); kb_save($wid, 'contact', ['phone' => '0500000111']);
$map = kb_map($wid)['text']; $is('the map lists services', [strpos($map, 'Alpha cabling') !== false, strpos($map, '120') === false], [true, true]);
$is('only known paths pass', kbl_paths($wid, ['services#2', 'nope', ['x'], 'tone', 'services#99']), ['services#2', 'tone']);
$is('a text list works too', kbl_paths($wid, 'services#1, contact'), ['services#1', 'contact']);
$r = kbl_read($wid, ['services#2']); $is('one item is read alone', [strpos($r, '77') !== false, strpos($r, 'Alpha') === false], [true, true]);
$c = function ($a) { return mcp_call('get_knowledge', $a, 'read', 0); }; $x = $c(['sections' => ['contact']]); $is('the tool reads a section', [empty($x['isError']), strpos($x['content'][0]['text'], '0500000111') !== false, strpos($x['content'][0]['text'], 'Alpha') === false], [true, true, true]);
$x = $c(['sections' => ['zzz']]); $is('an unknown section answers with the map', [!empty($x['isError']), strpos($x['content'][0]['text'], '[services]') !== false], [true, true]);
$x = mcp_call('list_knowledge_sections', [], 'read', 0); $is('the map tool', [empty($x['isError']), strpos($x['content'][0]['text'], 'Beta support') !== false], [true, true]);
$is('both tools need the same permission', mcp_tool_perms('list_knowledge_sections'), mcp_tool_perms('get_knowledge'));
$is('the map tool belongs to the section', mcp_tool_module('list_knowledge_sections'), 'knowledge');
$m = pl_prompt('اكتب منشور عن خدماتنا', 'Home', 'New', 'Text', ''); $m2 = pl_know($m, $map, ''); $is('the pilot gets the map', [strpos($m2[1]['content'], 'KNOWLEDGE:') !== false, strpos($m2[0]['content'], '"know"') !== false], [true, true]);
$is('facts come back once', strpos(pl_know($m2, '', $r)[1]['content'], 'COMPANY FACTS (already read') !== false, true);
$is('the plan asks for sections', pl_parse('{"know":["services",[1]],"steps":[],"more":true}')['know'], ['services']);
$is('a plan without it is unchanged', isset(pl_parse('{"steps":[]}')['know']), false);
foreach (['services', 'contact'] as $s) kb_save($wid, $s, (array)($old[$s] ?? []));
echo $bad ? "FAIL $bad of $n\n" : "OK kb_lookup: $n checks\n"; exit($bad ? 1 : 0);
