<?php
// الطوابير وطبقة خدمة النشر: نقل يُستكمل، زحمة لا تحجز العملية، عدّ محدود، ولا تعديل فوق نسخة قديمة. يعمل بعد posts_safe.php في البيئة نفسها
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php'; foreach (glob(__DIR__ . '/../modules/*.php') as $f) require $f;
$bad = 0; $n = 0; $is = function (string $w, $a, $b) use (&$bad, &$n) { $n++; if ($a !== $b) { $bad++; echo "FAIL $w: ", json_encode($a, JSON_UNESCAPED_UNICODE), ' wanted ', json_encode($b, JSON_UNESCAPED_UNICODE), "\n"; } };
$ctl = function (array $x = []) { return json_decode((string)file_get_contents(getenv('ZERNIO_BASE') . '/ctl', false, stream_context_create(['http' => ['method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => json_encode($x ?: new stdClass)]])), true); };
$db = db(); $db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Queue', ?, 'x', 'user')")->execute(['queue' . getmypid() . '@test.invalid']); $uid = (int)$db->lastInsertId();
$db->exec("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Queue', $uid, 'approved', 'active', NOW())"); $wid = (int)$db->lastInsertId(); $db->exec("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES ($wid, $uid, 'owner', 'active')");
save_connector($db, $wid, 'zernio', ['api_key' => 'k1'], ['profile_id' => 'prof1']); $GLOBALS['__ws_override'] = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch();
$z = ZernioMulti::forWorkspace($wid); $pid = (string)zernio_profile(); $fz = function () use ($z) { $z->freshen(); };
$iso = function (int $t) { return gmdate('Y-m-d\TH:i:s.000\Z', $t); }; $t0 = time() + 86400; $ps = [];
$mk = function (string $id, int $t, string $q = '', string $tx = '') use (&$ps, $iso, $pid) { $ps[$id] = ['_id' => $id, '_key' => 'k1', 'profileId' => $pid, 'status' => 'scheduled', 'content' => $tx ?: $id, 'scheduledFor' => $iso($t), 'platforms' => [['platform' => 'facebook', 'accountId' => 'acc_fb1']]] + ($q ? ['queuedFromProfile' => $pid, 'queueId' => $q] : []); };
$qs = ['queue1' => ['_id' => 'queue1', 'name' => 'Q1', 'slots' => [['dayOfWeek' => 1, 'time' => '10:00']], 'active' => true, 'timezone' => 'UTC', 'isDefault' => true], 'queue2' => ['_id' => 'queue2', 'name' => 'Q2', 'slots' => [['dayOfWeek' => 1, 'time' => '09:00']], 'active' => true, 'timezone' => 'UTC']];
$set = function (array $x = []) use ($ctl, &$ps, $qs, $fz) { $ctl($x + ['posts' => $ps, 'queues' => $qs, 'pg' => 1, 'busy' => 0, 'qstuck' => 0, 'fail' => [], 'seen' => [], 'log' => []]); $fz(); };
$st = ['s' => 'run', 'op' => 'mv', 'at' => time(), 'n' => 'Q2', 'to' => 'Q1', 'by' => 1]; $row = function () use ($db, $wid) { return $db->query("SELECT * FROM queue_jobs WHERE workspace_id = $wid")->fetch(); };
// 64: الخطة ليست في الإعدادات
for ($i = 0; $i < 40; $i++) $mk("postmv$i", $t0 + $i * 60, 'queue2'); $set(); prq_mv_start($z, $pid, $qs['queue2'], 'queue1', $st);
$is('plan is in its own table', [(string)setting('q_rj_' . $wid, ''), json_decode($row()['body'], true)['n'], prq_moving(), prq_active()], ['', 40, ['queue2', 'queue1'], true]);
// 62: يتوقف في المنتصف ثم يكمل، و61: طلب واحد لكل منشور
prq_run($z, 0); $is('stops with the plan kept', [$row() !== false, pub_queue_rs()['s'], prq_stalled()], [true, 'run', true]); $a = count($ctl()['log']); prq_run($z); $d = $ctl(); $x = pub_queue_rs();
$is('resumes, moves all, deletes the empty queue', [$x['s'], $x['moved'], $x['bad'], $x['del'], isset($d['queues']['queue2']), $row()], ['done', 40, 0, true, false, false]); $puts = count(array_filter($d['log'], function ($l) { return strpos($l, 'PUT') === 0 && strpos($l, 'queue') === false; })); $is('one write per post', $puts <= 40, true);
// 65: زحمة طويلة: العملية تخرج بموعد محفوظ
$set(['busy' => 1000]); prq_mv_start($z, $pid, $qs['queue2'], 'queue1', $st); $t = microtime(true); prq_run($z); $el = microtime(true) - $t; $r = $row(); $is('a busy service frees the process', [$el < 12, (int)$r['next_at'] > time(), prq_stalled(), isset($ctl()['queues']['queue2'])], [true, true, false, true]);
$ctl(['busy' => 0]); $db->exec("UPDATE queue_jobs SET next_at = 1"); $is('due again', prq_stalled(), true); prq_run($z); $x = pub_queue_rs(); $is('finishes after the rush', [$x['s'], $x['moved'], $x['del']], ['done', 40, true]);
// منشور نقله أحد أثناء التوقف يُترك، والطابور يبقى
$set(); prq_mv_start($z, $pid, $qs['queue2'], 'queue1', $st); $b = json_decode($row()['body'], true); $b['t0'] -= 600; $db->prepare('UPDATE queue_jobs SET body = ? WHERE workspace_id = ?')->execute([json_encode($b), $wid]); $p2 = $ctl()['posts']; unset($p2['postmv3']['queueId'], $p2['postmv3']['queuedFromProfile']); $ctl(['posts' => $p2]); $fz(); prq_run($z); $x = pub_queue_rs();
$is('a post moved by hand is left alone', [$x['moved'], $x['bad'], $x['del'], $ctl()['posts']['postmv3']['scheduledFor'] === $ps['postmv3']['scheduledFor']], [39, 1, false, true]);
// 58 و59 و60
$ps = []; for ($i = 0; $i < 3200; $i++) $mk("postc$i", $t0 + $i * 60, 'queue2'); $set(); $cut = false; $w = pub_queue_waiting($z, $pid, array_values($qs), false, $cut); $is('more than the limit is said', [$w['queue2']['n'], $cut], [3000, true]); $n0 = count($ctl()['seen']); pub_queue_waiting($z, $pid, array_values($qs), false, $cut); $is('counted from memory the second time', count($ctl()['seen']) - $n0, 0);
$j = ['pid' => $pid, 'from' => 'queue2', 'to' => 'queue1', 'st' => ['bad' => 0, 'why' => '']]; prq_mv_end($z, $j); $is('a partial count never deletes', [$j['st']['del'], $j['st']['why'] !== '', isset($ctl()['queues']['queue2'])], [false, true, true]);
$ps = array_slice($ps, 0, 3000, true); $set(); $cut = false; $is('exactly the limit is complete', [pub_queue_waiting($z, $pid, array_values($qs), true, $cut)['queue2']['n'], $cut], [3000, false]);
// 67: لا تعديل فوق نسخة قديمة، والعرض يقبلها
$ps = []; $mk('poststale1', $t0); $set(); Zernio::$noCache = false; pub_get_post($z, 'poststale1'); $get = function () use ($z) { try { return pub_get_post($z, 'poststale1')['_id'] ?? 'none'; } catch (ZernioException $e) { return (int)$e->status; } };
$ctl(['gone' => 503]); Zernio::$noCache = true; $is('a live read refuses the old copy', $get(), 503); Zernio::$staleOk = true; $is('a refreshed page shows it', $get(), 'poststale1'); Zernio::$staleOk = false; Zernio::$noCache = false; $ctl(['gone' => 0]);
// 68 و61: لا قراءة زائدة قبل التعديل
$ctl(['seen1' => 0]); $fz(); $p = pub_get_post($z, 'poststale1'); $g = $ctl()['seen1']; pub_update_post($z, 'poststale1', ['content' => 'new text'], $p); $is('the given copy is enough', $ctl()['seen1'] - $g, 0); $v = pver_list('poststale1'); $is('and the version is kept', count($v), 1);
// 66
$db->exec("DELETE FROM settings WHERE name = 'q_best_$wid'");
echo $bad ? "$bad failed of $n\n" : "queues: all $n passed\n"; exit($bad ? 1 : 0);
