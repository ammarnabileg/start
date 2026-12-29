<?php
// إعدادات العملاء: مديران يحفظان معًا، والاسترجاع بعد حذف المرحلة، وحذف المسار، وبقاء المكتوب بعد خطأ. يُشغّل من run.sh على قاعدة اختبار، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$base = getenv('TEST_BASE2'); $bad = 0; $n = 0; $db = db(); $jar = tempnam(sys_get_temp_dir(), 'jar');
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . mb_substr(json_encode($got, JSON_UNESCAPED_UNICODE), 0, 700) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$web = function (string $q, ?array $post = null) use ($base, $jar): string { $c = curl_init($base . '/index.php?' . $q); $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 40]; if ($post !== null) $o += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]; curl_setopt_array($c, $o); return (string)curl_exec($c); };
$mail = 'cs' . getmypid() . '@test.invalid'; $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Cs', ?, ?, 'user')")->execute([$mail, password_hash('Safe-pass-1', PASSWORD_DEFAULT)]); $uid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Cs', ?, 'approved', 'active', NOW())")->execute([$uid]); $wid = (int)$db->lastInsertId(); $db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $uid]);
$tok = function (string $h): string { return preg_match('/name="_csrf" value="([^"]+)"/', $h, $m) ? $m[1] : ''; }; $web('p=pref&lang=ar'); $web('p=login', ['_csrf' => $tok($web('p=login')), 'email' => $mail, 'password' => 'Safe-pass-1']);
// نموذج كما يرسله المتصفح من صفحة فُتحت الآن
$form = function (string $act) use ($web): array {
    $d = new DOMDocument(); @$d->loadHTML('<?xml encoding="utf-8">' . $web('p=crm_settings')); $x = new DOMXPath($d); $f = $x->query("//form[.//input[@name='action' and @value='$act']]")->item(0); $o = []; if (!$f) return $o;
    foreach ($x->query('.//input|.//select|.//textarea', $f) as $e) { $k = $e->getAttribute('name'); if ($k === '' || $e->hasAttribute('disabled')) continue;
        if ($e->nodeName === 'select') { $s = $x->query('.//option[@selected]', $e)->item(0) ?: $x->query('.//option', $e)->item(0); $o[$k] = $s ? $s->getAttribute('value') : ''; } elseif ($e->nodeName === 'textarea') $o[$k] = $e->textContent;
        elseif ($e->getAttribute('type') === 'checkbox') { if ($e->hasAttribute('checked')) $o[$k] = $e->getAttribute('value') ?: 'on'; } else $o[$k] = $e->getAttribute('value'); } return $o; };
$send = function (array $f) use ($web): string { $q = []; foreach ($f as $k => $v) $q[] = urlencode($k) . '=' . urlencode((string)$v); parse_str(implode('&', $q), $p); return $web('p=crm_settings', $p); };
$cfg = function (string $k) use ($db, $wid): array { $s = $db->prepare('SELECT value FROM settings WHERE name = ?'); $s->execute([$k . $wid]); return json_decode((string)$s->fetchColumn(), true) ?: []; };
$old = function (string $h) { return preg_match('/window\.CSET = (\{.*?\});<\/script>/s', $h, $m) ? (json_decode($m[1], true)['old'] ?? null) : 'no page'; };
$lead = function (array $x) use ($db, $wid): int { $x += ['workspace_id' => $wid, 'name' => 'ZZ', 'source' => 'manual', 'stage' => 'new']; $db->prepare('INSERT INTO crm_leads (' . implode(',', array_keys($x)) . ') VALUES (' . rtrim(str_repeat('?,', count($x)), ',') . ')')->execute(array_values($x)); return (int)$db->lastInsertId(); };
$row = function (int $id) use ($db) { return $db->query("SELECT * FROM crm_leads WHERE id = $id")->fetch(PDO::FETCH_ASSOC); };
$is('page opens', count($form('stages')) > 10, true);
// 02
$a = $b = $form('stages'); $a['label[contacted]'] = 'ZZ اتصلنا'; $a['new_label'] = 'ZZ تفاوض'; $send($a); $b['color[qualified]'] = 'rose'; $send($b); $c = $cfg('crm_stages_');
$is('02 stages: both edits stay', [$c['labels']['contacted'] ?? null, $c['colors']['qualified'] ?? null, count($c['custom'] ?? [])], ['ZZ اتصلنا', 'rose', 1]); $key = (string)$c['custom'][0]['key'];
$a = $form('stages'); $a['label[contacted]'] = 'تم التواصل'; $send($a); $is('02 a name can go back to the default', isset($cfg('crm_stages_')['labels']['contacted']), false);
$a = $form('pipes'); $a['new_pipe'] = 'ZZ توظيف'; $send($a); $a = $form('pipes'); $a['new_pipe'] = 'ZZ شراكات'; $send($a); [$p0, $p1, $p2] = array_column($cfg('crm_pipes_'), 'key');
$a = $b = $form('pipes'); $a["pl[$p1]"] = 'ZZ توظيف جديد'; $send($a); $b["pl_en[$p2]"] = 'Partners'; $send($b); $c = array_column($cfg('crm_pipes_'), null, 'key'); $is('02 pipelines: both edits stay', [$c[$p1]['label'], $c[$p2]['label_en']], ['ZZ توظيف جديد', 'Partners']);
$k = array_values(array_diff(array_keys(crm_lost_defaults()), ['other'])); $a = $b = $form('lost'); $a["ar[$k[0]]"] = 'ZZ سبب'; unset($a["on[$k[1]]"]); $send($a); $b["en[$k[2]]"] = 'ZZ reason'; unset($b["on[$k[3]]"]); $send($b); $c = $cfg('crm_lost_');
$is('02 reasons: both edits stay', [$c['labels'][$k[0]]['ar'] ?? null, $c['labels'][$k[2]]['en'] ?? null, array_values(array_intersect($k, $c['off']))], ['ZZ سبب', 'ZZ reason', [$k[1], $k[3]]]);
$a = $form('lost'); $a["on[$k[1]]"] = 1; $send($a); $is('02 a hidden reason can be shown again', $cfg('crm_lost_')['off'], [$k[3]]);
// 03
$a = $b = $form('mailtpl'); $a['on'] = 1; $a['sig'] = "ZZ sig\nline 2"; $a['logo'] = $base . '/zz.png'; $send($a); $b['footer'] = 'ZZ foot'; $send($b); $c = $cfg('crm_mail_tpl_');
$is('03 signature and logo stay', [$c['sig'], $c['logo'], $c['footer'], (int)$c['on']], ["ZZ sig\nline 2", $base . '/zz.png', 'ZZ foot', 1]);
$a = $b = $form('mailtpl'); $a['footer'] = 'ZZ first'; $send($a); $b['footer'] = 'ZZ second'; $h = $send($b); $is('03 the same field is not overwritten in silence', [$cfg('crm_mail_tpl_')['footer'], strpos(html_entity_decode($h, ENT_QUOTES), '«ZZ first»') !== false, $old($h)['f'] ?? null], ['ZZ first', true, ['footer' => 'ZZ second']]);
$a = $form('mailtpl'); $a['footer'] = 'ZZ second'; unset($a['on']); $send($a); $is('03 saving again replaces it', [$cfg('crm_mail_tpl_')['footer'], (int)$cfg('crm_mail_tpl_')['on']], ['ZZ second', 0]);
// 05
$a = $form('stages'); $a['label[qualified]'] = 'ZZ مهتم'; $a['new_label'] = $a['label[won]']; $h = $send($a); $o = $old($h)['f'] ?? []; $is('05 only what was typed comes back', [$o['label[qualified]'] ?? null, $o['new_label'] ?? null, isset($o['label[new]']), isset($cfg('crm_stages_')['labels']['qualified'])], ['ZZ مهتم', $a['label[won]'], false, false]); $is('05 once only', $old($web('p=crm_settings')), null);
// 01
$l = $lead(['stage' => $key, 'phone' => '+966509990001']); $l2 = $lead(['stage' => $key]); $api = $tok($web('p=crm_settings')); $j = function (array $p) use ($web, $api) { $r = $web('p=crm_leads', $p + ['_csrf' => $api]); return json_decode(substr($r, (int)strpos($r, '{')), true) ?: ['raw' => mb_substr(strip_tags($r), 0, 200)]; };
$r = $j(['action' => 'delete', 'id' => $l]); $tid = (int)$db->query("SELECT id FROM crm_trash WHERE workspace_id = $wid AND lead_id = $l")->fetchColumn(); $is('01 contact is in the trash', $tid > 0, true);
$a = $form('stages'); $a["del[$key]"] = 1; $h = $send($a); $is('01 a stage with contacts stays', count($cfg('crm_stages_')['custom']), 1); $db->exec("UPDATE crm_leads SET stage = 'contacted' WHERE id = $l2");
$a = $form('stages'); $a["del[$key]"] = 1; $h = html_entity_decode($send($a), ENT_QUOTES); $is('01 deleting tells about the trash', [count($cfg('crm_stages_')['custom']), strpos($h, 'في المحذوفات 1 من عملائها') !== false], [0, true]);
$r = $j(['action' => 'restore', 'trash' => $tid]); $is('01 restored under New, with a note', [$r['ok'] ?? $r, $row($l)['stage'] ?? null, strpos($r['note'] ?? '', 'جديد') !== false], [true, 'new', true]);
// 04
$l3 = $lead(['pipeline' => $p1, 'tags' => 'vip']); $l4 = $lead(['pipeline' => $p1]); $h = $web('p=crm_settings'); $is('04 the count is on the page', strpos($h, "name=\"pdel[$p1]\" value=\"1\" data-n=\"2\"") !== false, true);
$a = $form('pipes'); $a["pdel[$p1]"] = 1; $a["pto[$p1]"] = $p2; $h = html_entity_decode($send($a), ENT_QUOTES); $is('04 moved to the chosen pipeline with a tag', [$row($l3)['pipeline'], $row($l3)['tags'], $row($l4)['tags'], strpos($h, 'نُقل 2 من العملاء') !== false], [$p2, 'vip, ZZ توظيف جديد', 'ZZ توظيف جديد', true]);
$a = $form('pipes'); $a["pdel[$p2]"] = 1; $a["pto[$p2]"] = 'zz-unknown'; $send($a); $is('04 an unknown target means Sales', [$row($l3)['pipeline'], $row($l3)['tags']], ['sales', 'vip, ZZ توظيف جديد, ZZ شراكات']);
echo $bad ? "crm settings: $bad failed of $n\n" : "OK customer settings: $n checks\n"; exit($bad ? 1 : 0);
