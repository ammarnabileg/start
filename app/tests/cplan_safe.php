<?php
// خطة المحتوى: صحة نتيجة الصور والنص، والرصيد. يُشغّل من run.sh على قاعدة اختبار وخدمة وهمية، ولا يعمل من الموقع
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; foreach (['ai', 'ai_kb', 'zernio'] as $f) require_once __DIR__ . '/../' . $f . '.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require_once $f;
$mk = getenv('MOCK_CPLAN'); $bad = $n = 0; $db = db();
$is = function (string $what, $got, $want) use (&$bad, &$n) { $n++; if ($got !== $want) { $bad++; echo "FAIL $what: " . json_encode($got, JSON_UNESCAPED_UNICODE) . ' wanted ' . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n"; } };
$set = function (array $a) use ($mk) { file_put_contents($mk, json_encode($a, JSON_UNESCAPED_UNICODE)); file_put_contents($mk . '.log', ''); };
$calls = function () use ($mk) { return array_map(function ($l) { return json_decode($l, true); }, file($mk . '.log', FILE_IGNORE_NEW_LINES) ?: []); };
$db->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('Safe', ?, 'x', 'user')")->execute(['cp' . getmypid() . '@test.invalid']); $uid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('Safe', ?, 'approved', 'active', NOW())")->execute([$uid]); $wid = (int)$db->lastInsertId();
$db->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, 'owner', 'active')")->execute([$wid, $uid]);
save_connector($db, $wid, 'openai', ['api_key' => 'sk-test'], ['model' => 'gpt-5']);
$GLOBALS['__ws_override'] = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch();
$plan = function (array $o = [], string $st = 'review', string $sg = 'done') use ($db, $wid, $uid) { $db->prepare('INSERT INTO cp_plans (workspace_id, user_id, name, goal, cnt, opts, refs, stage, status) VALUES (?, ?, "P", "g", 5, ?, "[]", ?, ?)')->execute([$wid, $uid, json_encode($o ?: new stdClass()), $sg, $st]); return (int)$db->lastInsertId(); };
$car = json_encode(array_map(function ($i) { return ['role' => 'r', 'title' => 'عنوان الشريحة ' . $i, 'body' => 'b', 'visual' => 'v', 'layout' => 'l']; }, [1, 2, 3, 4, 5]), JSON_UNESCAPED_UNICODE);
$item = function (int $p, int $q, array $v = []) use ($db, $wid, $car) { $v += ['plan_id' => $p, 'workspace_id' => $wid, 'seq' => $q, 'topic' => '{"title":"T"}', 'linkedin' => "نص $q", 'x' => "ق $q", 'headline' => "عنوان المنشور $q", 'image_prompt' => 'p', 'video_prompt' => 'v', 'carousel' => $car, 'status' => 'draft']; $db->prepare('INSERT INTO cp_items (' . implode(',', array_keys($v)) . ') VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')')->execute(array_values($v)); return (int)$db->lastInsertId(); };
$job = function (int $p, int $i, array $v) use ($db, $wid) { $v += ['plan_id' => $p, 'item_id' => $i, 'workspace_id' => $wid]; $db->prepare('INSERT INTO cp_jobs (' . implode(',', array_keys($v)) . ') VALUES (' . implode(',', array_fill(0, count($v), '?')) . ')')->execute(array_values($v)); return (int)$db->lastInsertId(); };
$img = function (int $w = 300, int $h = 375) use ($wid) { $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, random_int(0, 255), random_int(0, 255), random_int(0, 255))); $f = tempnam(sys_get_temp_dir(), 'ct') . '.png'; imagepng($im, $f); return (int)media_store_path($wid, $f, 't' . uniqid() . '.png', 'image/png', media_ai_folder())['id']; };
$v = function (string $q) use ($db) { return $db->query($q)->fetchColumn(); };
$size = function (int $m) use ($wid) { $z = getimagesize(media_file_path($wid, media_get($wid, $m))); return [$z[0], $z[1]]; };

// 11: شريحة علقت مرتين: ما اكتمل من الكاروسيل يُركّب
$p = $plan(['design_mode' => 'ai']); $i = $item($p, 1); for ($k = 0; $k < 4; $k++) $job($p, $i, ['kind' => 'carousel', 'slide' => $k, 'status' => 'done', 'result' => json_encode([$img()])]);
$j = $job($p, $i, ['kind' => 'carousel', 'slide' => 4, 'status' => 'running', 'tries' => 2, 'updated_at' => gmdate('Y-m-d H:i:s', time() - 90000)]); cpl_jobs_tick($p);
$it = cpl_item($i); $is('stuck slide fails and the rest is assembled', [$v("SELECT status FROM cp_jobs WHERE id = $j"), count($it['media_ids']), $it['fmt']], ['failed', 4, 'carousel']);
// 4: عنوان الشريحة يُكتب في وضع الذكاء، وصورة المنشور لا يُكتب فوقها
$is('carousel slides carry their title in AI mode', $it['media_ids'][0] !== $it['media_raw'][0], true); $r = $img(); $is('AI image is left alone', cpl_compose_media(cpl_plan($p), $r, 'عنوان هنا'), $r);
// 12: الفيديو بلا رقم طلب، والفيديو القديم
$i2 = $item($p, 2); $a = $job($p, $i2, ['kind' => 'video', 'status' => 'running', 'tries' => 1]); $b = $job($p, $i2, ['kind' => 'video', 'status' => 'running', 'ext_id' => 'x1', 'updated_at' => gmdate('Y-m-d H:i:s', time() - 86400 * 2)]); $c = $job($p, $i2, ['kind' => 'video', 'status' => 'running', 'ext_id' => 'x2']);
cpl_jobs_tick($p); $is('video without an id or too old fails, a fresh one stays', array_column($db->query("SELECT status FROM cp_jobs WHERE id IN ($a,$b,$c) ORDER BY id")->fetchAll(), 'status'), ['failed', 'failed', 'running']); $db->exec("DELETE FROM cp_jobs WHERE id = $c");
// 13: إيقاف من طلب آخر يُرى رغم الإعدادات المحفوظة في الذاكرة
setting('x'); $db->prepare('INSERT INTO settings (name, value) VALUES (?, "1")')->execute(['cpl_hold_' . $p]); $i3 = $item($p, 3); $job($p, $i3, ['kind' => 'image', 'status' => 'queued']); $set([]); $is('pause is seen by a running process', [cpl_held($p), cpl_jobs_burst($p), count($calls())], [true, 0, 0]);
$db->prepare('DELETE FROM settings WHERE name = ?')->execute(['cpl_hold_' . $p]); $is('resume is seen too', cpl_held($p), false);
// 9 و16: الصورة تُقص للنسبة، والتصميم اليدوي يذهب للسجل
$db->prepare('UPDATE cp_items SET design_doc = ? WHERE id = ?')->execute(['{"objects":[1]}', $i3]); $is('image job runs', cpl_jobs_burst($p), 1); $it = cpl_item($i3); $is('saved image is 4:5', $size((int)$it['media_raw'][0]), [1024, 1280]);
$is('old design kept as a version', [$it['has_doc'], $it['n_vers'], json_decode($v("SELECT design_doc_hist FROM cp_items WHERE id = $i3"), true)[0]['doc']], [0, 1, '{"objects":[1]}']); $is('crop is not left on', isset($GLOBALS['img_crop']), false);
$pr = json_encode($calls(), JSON_UNESCAPED_UNICODE); $is('prompt has the safe area, high quality', [strpos($pr, 'SAFE AREA: the outer 9% at the top and bottom') !== false, strpos($pr, 'high') !== false], [true, true]);
foreach (['9:16' => [864, 1536], '16:9' => [1536, 864], '1:1' => [1024, 1024]] as $ap => $wh) { $q = $plan(['design_mode' => 'photo', 'aspect' => $ap]); $x = $item($q, 1); $job($q, $x, ['kind' => 'image', 'status' => 'queued']); cpl_jobs_tick($q); $is("crop $ap", $size((int)cpl_item($x)['media_raw'][0]), $wh); $is("note $ap", cpl_crop_note(cpl_plan($q), []) !== '', $ap !== '1:1'); }
$q = $plan(['design_mode' => 'layout']); $is('templates crop by themselves', cpl_crop_to(cpl_plan($q)), null);
// 14 و15: التصحيح لا يمسح تعديل المستخدم ولا اعتماده، ويحفظ نسخة
$fix = function (array $sql) use ($set, $item, $plan, $v) { $p = $plan(); $i = $item($p, 1); $set(['text' => json_encode(['linkedin' => 'نص مصحح', 'headline' => 'عنوان مصحح جديد'], JSON_UNESCAPED_UNICODE), 'sql' => array_map(function ($s) use ($i) { return str_replace('#', (string)$i, $s); }, $sql)]); foreach (cpl_items($p) as $x) cpl_do_fix(cpl_plan($p), $x); return [cpl_item($i), $v("SELECT value FROM settings WHERE name = 'cpl_prev_$i'")]; };
[$x, $pv] = $fix([]); $is('fix saved with a backup', [$x['linkedin'], json_decode((string)$pv, true)['linkedin'] ?? null, $x['fix_tries']], ['نص مصحح', 'نص 1', 1]);
[$x, $pv] = $fix(['UPDATE cp_items SET linkedin = "كتبته بيدي" WHERE id = #']); $is('user edit survives the fix', [$x['linkedin'], $x['headline'], $pv], ['كتبته بيدي', 'عنوان المنشور 1', false]);
[$x, $pv] = $fix(['UPDATE cp_items SET status = "approved" WHERE id = #']); $is('approved post is untouched', [$x['linkedin'], $x['status']], ['نص 1', 'approved']);
[$x, $pv] = $fix(["INSERT INTO settings (name, value) VALUES ('cpl_prev_#', '{\"linkedin\":\"الأصل\"}')"]); $is('an older backup is kept', [$x['linkedin'], json_decode((string)$pv, true)['linkedin']], ['نص مصحح', 'الأصل']);
// 47: تخطّاه المستخدم أثناء الكتابة
$p4 = $plan(['video' => false, 'carousel' => false, 'qc' => false], 'generating', 'posts'); $i4 = $item($p4, 1, ['status' => 'pending', 'linkedin' => null, 'x' => null, 'headline' => null, 'image_prompt' => null, 'carousel' => null]);
$post = json_encode(['posts' => [['n' => 1, 'linkedin' => 'نص جديد #وسم', 'x' => 'قصير', 'headline' => 'عنوان جديد هنا', 'image_prompt' => 'p']]], JSON_UNESCAPED_UNICODE);
$set(['text' => $post, 'sql' => ["UPDATE cp_items SET status = 'skipped' WHERE id = $i4"]]); $s = cpl_step($p4); $lg = (string)$v("SELECT log FROM cp_plans WHERE id = $p4"); $is('skipped while writing: not reported as written, not a failure', [cpl_item($i4)['linkedin'], (int)$v("SELECT fails FROM cp_plans WHERE id = $p4"), strpos(json_encode($s['log'], JSON_UNESCAPED_UNICODE), 'did not save') !== false, strpos(json_encode($s['log'], JSON_UNESCAPED_UNICODE), '1 posts') !== false], [null, 0, true, false]);
$db->exec("UPDATE cp_items SET status = 'pending' WHERE id = $i4"); $set(['text' => $post]); cpl_step($p4); $is('normal writing still works', cpl_item($i4)['linkedin'], 'نص جديد #وسم');
// 43 و44: تصميم للكل: كل منشور مرة واحدة، وإعادة المراجعة
$p5 = $plan(['design_mode' => 'photo']); $ids = []; for ($k = 1; $k <= 6; $k++) { $m = $img(); $ids[] = $item($p5, 7 - $k, ['fmt' => 'image', 'media_ids' => "[$m]", 'media_raw' => "[$m]", 'media_id' => $m, 'status' => 'approved']); }
save_setting('post_approval_' . $wid, '1'); $GLOBALS['__ws_override']['my_role'] = 'editor'; $tot = 0; $nx = $ps = null; $a = cpl_restamp_text_all($p5, ['txt_pos' => 'top'], 0, 4, $tot, $nx, $ps); $is('first page', [$a, $tot, $nx, $ps], [4, 6, $ids[3], 4]);
$db->exec("UPDATE cp_items SET fmt = NULL WHERE id = {$ids[0]}"); $a = cpl_restamp_text_all($p5, ['txt_pos' => 'top'], $nx, 4, $tot, $nx, $ps); $is('second page skips nothing', [$a, $nx, $ps], [2, null, 5]);
$is('approved posts go back to review', [(int)$v("SELECT COUNT(*) FROM cp_items WHERE plan_id = $p5 AND status = 'draft'"), (int)$v("SELECT COUNT(*) FROM cp_items WHERE plan_id = $p5 AND txt_opts LIKE '%top%'")], [can('posts.manage') ? 0 : 6, 6]);
// 17: التقدير يطابق ما سيُطلب
$is('AI mode is always high', [cpl_img_quality(['opts' => '{"design_mode":"ai","img_q":"medium"}']), cpl_img_quality(['opts' => '{"design_mode":"photo","img_q":"medium"}'])], ['high', 'medium']);
echo $bad ? "$bad of $n failed\n" : "cplan: all $n passed\n"; exit($bad ? 1 : 0);
