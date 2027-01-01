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

$old = $item($plan(), 1); if (!(int)$v("SELECT COUNT(*) FROM settings WHERE name = 'cpl_x_on'")) { $db->prepare('INSERT INTO settings (name, value) VALUES (?, ?)')->execute(['cpl_prev_' . $old, '{"linkedin":"قديم"}']); } else $db->exec("UPDATE cp_items SET x_prev = '{\"linkedin\":\"قديم\"}' WHERE id = $old"); // نسخة بالشكل القديم قبل نقلها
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
$fix = function (array $sql) use ($set, $item, $plan, $v) { $p = $plan(); $i = $item($p, 1); $set(['text' => json_encode(['linkedin' => 'نص مصحح', 'headline' => 'عنوان مصحح جديد'], JSON_UNESCAPED_UNICODE), 'sql' => array_map(function ($s) use ($i) { return str_replace('#', (string)$i, $s); }, $sql)]); foreach (cpl_items($p) as $x) cpl_do_fix(cpl_plan($p), $x); return [cpl_item($i), ($v("SELECT x_prev FROM cp_items WHERE id = $i") ?? false)]; };
[$x, $pv] = $fix([]); $is('fix saved with a backup', [$x['linkedin'], json_decode((string)$pv, true)['linkedin'] ?? null, $x['fix_tries']], ['نص مصحح', 'نص 1', 1]);
[$x, $pv] = $fix(['UPDATE cp_items SET linkedin = "كتبته بيدي" WHERE id = #']); $is('user edit survives the fix', [$x['linkedin'], $x['headline'], $pv], ['كتبته بيدي', 'عنوان المنشور 1', false]);
[$x, $pv] = $fix(['UPDATE cp_items SET status = "approved" WHERE id = #']); $is('approved post is untouched', [$x['linkedin'], $x['status']], ['نص 1', 'approved']);
[$x, $pv] = $fix(["UPDATE cp_items SET x_prev = '{\"linkedin\":\"الأصل\"}' WHERE id = #"]); $is('an older backup is kept', [$x['linkedin'], json_decode((string)$pv, true)['linkedin']], ['نص مصحح', 'الأصل']);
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
// ===== الدفعة الثانية =====
// 34: النقل إلى الأعمدة: القيم تنتقل مرة واحدة، والإعدادات اليتيمة لا تُمس (يُفحص في عملية جديدة لأن الحالة محفوظة في الذاكرة)
$p = $plan(); $i = $item($p, 1); $is('no backups left in settings', (int)$v("SELECT COUNT(*) FROM settings WHERE name = 'cpl_prev_$old'"), 0); $is('moved backup is readable', [json_decode(cpl_x($old, 'prev'), true)['linkedin'], (int)cpl_item($old)['has_prev'], (int)cpl_item($i)['has_prev']], ['قديم', 1, 0]);
// 23 و32 و33: فشل خطوة لا يُعاد في الحال، والموقوفة لا تحجز الدور
$db->exec("UPDATE cp_plans SET status = 'done'"); $db->exec("UPDATE cp_jobs SET status = 'failed' WHERE status IN ('queued','running')"); $hold = []; for ($k = 0; $k < 5; $k++) { $hold[] = $h = $plan(['qc' => false], 'generating', 'posts'); $item($h, 1, ['status' => 'pending', 'linkedin' => null]); save_setting('cpl_hold_' . $h, '1'); }
$is('nothing pending when all are paused', cpl_pending_any(), false);
$p = $plan(['video' => false, 'carousel' => false, 'qc' => false], 'generating', 'posts'); $i = $item($p, 1, ['status' => 'pending', 'linkedin' => null, 'x' => null, 'headline' => null, 'image_prompt' => null]); $q = $plan(['video' => false, 'carousel' => false, 'qc' => false], 'generating', 'posts'); $i2 = $item($q, 1, ['status' => 'pending', 'linkedin' => null, 'x' => null, 'headline' => null, 'image_prompt' => null]);
$set(['text' => 'كلام بلا بيانات']); cpl_tick($wid); $is('one failure per plan, others get their turn', [(int)$v("SELECT fails FROM cp_plans WHERE id = $p"), (int)$v("SELECT fails FROM cp_plans WHERE id = $q")], [1, 1]); $is('waiting plans do not wake the cron', cpl_pending_any(), false);
$set(['text' => $post]); cpl_tick($wid); $is('still waiting', cpl_item($i)['linkedin'], null); $db->exec("UPDATE cp_plans SET updated_at = NOW() - INTERVAL 2 MINUTE WHERE id = $p"); cpl_tick($wid); $is('retried after the delay', [cpl_item($i)['linkedin'], cpl_item($i2)['linkedin']], ['نص جديد #وسم', null]); $db->exec("UPDATE cp_plans SET status = 'done'");
// 26
unset($GLOBALS['ai_no_humanize_style'], $GLOBALS['img_no_trim']); $GLOBALS['ai_usage_ref'] = 'x'; $p = $plan(['video' => false, 'carousel' => false, 'qc' => false], 'generating', 'posts'); $i = $item($p, 1, ['status' => 'pending', 'linkedin' => null]); $set(['text' => $post]); cpl_step($p); $i = $item($p, 2); $job($p, $i, ['kind' => 'image', 'status' => 'queued']); cpl_jobs_burst($p);
$is('globals are restored', [$GLOBALS['ai_usage_ref'] ?? null, isset($GLOBALS['ai_no_humanize_style']), isset($GLOBALS['img_no_trim']), isset($GLOBALS['cpl_scan_q'])], ['x', false, false, false]); unset($GLOBALS['ai_usage_ref']);
// 27: الأفكار مكتملة: لا نداء
$p = $plan(['topics_first' => true], 'generating', 'outline'); for ($k = 1; $k <= 5; $k++) $item($p, $k, ['status' => 'pending', 'linkedin' => null]); $set([]); cpl_step($p); $is('a full outline asks for nothing', [count($calls()), $v("SELECT status FROM cp_plans WHERE id = $p"), (int)$v("SELECT COUNT(*) FROM cp_items WHERE plan_id = $p")], [0, 'topics', 5]);
// 24: خمس صور دفعة واحدة، وصورة وصلت ثم انقطع التشغيل
$p = $plan(['design_mode' => 'photo']); $set([]); $is5 = []; for ($k = 1; $k <= 5; $k++) { $is5[] = $x = $item($p, $k); $job($p, $x, ['kind' => 'image', 'status' => 'queued']); } $is('five at once', [cpl_jobs_burst($p), count($calls()), count(array_filter($is5, function ($x) { return count(cpl_item($x)['media_ids']) === 1; }))], [5, 5, 5]);
$x = $item($p, 6); $m = $img(); $j = $job($p, $x, ['kind' => 'image', 'status' => 'running', 'tries' => 1, 'result' => "[$m]"]); $set([]); cpl_jobs_burst($p); $is('a saved image survives a crash without a new call', [$v("SELECT status FROM cp_jobs WHERE id = $j"), cpl_item($x)['media_raw'], count($calls())], ['done', [$m], 0]);
// 25: المفتاح مرفوض: نداءات الدفعة وحدها، ورسالة واحدة
foreach (['burst' => 401, 'single' => 402] as $how => $code) { $p = $plan(['design_mode' => 'photo']); for ($k = 1; $k <= 8; $k++) { $x = $item($p, $k); $job($p, $x, ['kind' => 'image', 'status' => 'queued']); } $set(['code' => $code]); if ($how === 'burst') cpl_jobs_burst($p); else cpl_jobs_tick($p); cpl_jobs_burst($p);
    $is("stops on $code ($how)", [count($calls()), (int)$v("SELECT COUNT(*) FROM cp_jobs WHERE plan_id = $p AND status = 'failed'"), count(array_filter(cpl_status(cpl_plan($p))['log'], function ($l) { return $l['k'] === 'err'; }))], [$how === 'burst' ? 5 : 1, 8, $how === 'burst' ? 1 : 2]); }
$p = $plan(['design_mode' => 'photo']); $x = $item($p, 1); $j = $job($p, $x, ['kind' => 'image', 'status' => 'queued']); $set(['code' => 500]); cpl_jobs_burst($p); $is('a server error is retried', $v("SELECT status FROM cp_jobs WHERE id = $j"), 'queued');
// 31: التصحيح يرى التكرار كما كان
$p = $plan(['video' => false, 'carousel' => false]); $ok = str_repeat('كلمة ', 80) . '#وسم'; $ip = str_repeat('word ', 120); $a = $item($p, 1, ['headline' => 'عنوان واحد', 'linkedin' => $ok, 'image_prompt' => $ip, 'topic' => '{"title":"أ"}']); $b = $item($p, 2, ['headline' => 'عنوان واحد', 'linkedin' => $ok, 'image_prompt' => $ip, 'topic' => '{"title":"ب"}']); $f = []; foreach (cpl_items($p) as $r) $f[$r['id']] = $r['fix'];
$is('same findings as the full list', [cpl_fix_row(cpl_plan($p), $a)['fix'], cpl_fix_row(cpl_plan($p), $b)['fix'], cpl_fix_row(cpl_plan($p))['id']], [$f[$a], $f[$b], $f[$a] ? $a : $b]);
// 35: النسخ الوسيطة والمستبدلة إلى السلة، وما يُستخدم يبقى
$p = $plan(['design_mode' => 'photo']); $m = $img(); $x = $item($p, 1, ['fmt' => 'image', 'media_ids' => "[$m]", 'media_raw' => "[$m]", 'media_id' => $m]); $live = function () use ($v, $wid) { return (int)$v("SELECT COUNT(*) FROM media_files WHERE workspace_id = $wid AND deleted_at IS NULL"); }; $n0 = $live(); foreach ([60, 80, 100, 120] as $sc) cpl_restamp_text($x, ['txt_scale' => $sc]); $last = (int)cpl_item($x)['media_ids'][0];
$is('four edits leave one new file, the source stays', [$live() - $n0, media_get($wid, $m)['deleted_at']], [1, null]); media_log_use($wid, $last, 'post', 'z'); cpl_restamp_text($x, ['txt_scale' => 70]); $is('a used file is kept', media_get($wid, $last)['deleted_at'], null);
// 37 و38
$g = tempnam(sys_get_temp_dir(), 'ct') . '.png'; $im = imagecreatetruecolor(900, 900); for ($a = 0; $a < 9; $a++) imagefilledrectangle($im, ($a % 3) * 300, intdiv($a, 3) * 300, ($a % 3) * 300 + 299, intdiv($a, 3) * 300 + 299, imagecolorallocate($im, 20 + $a * 25, 200 - $a * 20, ($a * 90) % 255)); imagepng($im, $g);
$t1 = cpl_ref_tiles($g); $c1 = array_map('md5_file', $t1); array_map('unlink', $t1); $t2 = cpl_ref_tiles($g); $is('tiles come from the cache unchanged', [$c1 !== [], array_map('md5_file', $t2), count(glob(UPLOADS_DIR . '/cache/ref/' . sha1_file($g) . '-*'))], [true, $c1, count($c1) + 1]);
$hd = "\x89PNG\r\n\x1a\n" . "\0\0\0\rIHDR" . pack('NN', 9000, 9000) . "\x08\x02\0\0\0"; file_put_contents($g, $hd . pack('N', crc32(substr($hd, 12)))); $is('a huge image is refused before decoding', [cpl_img_fits($g), cpl_ref_tiles($g), cpl_small_image($g)], [false, [], '']);
// 41
$p = $plan(); for ($k = 0; $k < 205; $k++) cpl_log($p, 'x'); $l = cpl_status(cpl_plan($p))['log']; $is('log lines are numbered past the cut', [count($l), $l[199]['i'], $l[0]['i']], [200, 205, 6]);
// صورة بأسلوب المرجع في الدفعة المتوازية: الوصفة محفوظة قبل الختم، والمرجع صالح للمرة التالية
$p = $plan(['design_mode' => 'ai', 'aspect' => '4:5']); $db->prepare('UPDATE cp_plans SET refs = ? WHERE id = ?')->execute([json_encode([$img(900, 1125)]), $p]); $a = $item($p, 1); $b = $item($p, 2); foreach ([$a, $b] as $i) $job($p, $i, ['kind' => 'image', 'status' => 'queued']);
$set(['text' => '{"world":"w","light":"l","camera":"c","finish":"f","accent":"#00ff00","headline":{"x":10,"y":5,"w":80,"h":20,"align":"center","lines":1,"cap":6,"color":"#ffffff"},"logo":{"corner":"none","w":0},"hero":"a key","why":"y","scene":"a key on a table","scene_text":[]}']);
$is('reference images are made', cpl_jobs_burst($p), 2); foreach ([$a, $b] as $k => $i) { $it = cpl_item($i); $is("image $k keeps its recipe", [crf_of((int)$it['media_raw'][0])['hero'] ?? '', $size((int)$it['media_ids'][0])], ['a key', [1080, 1350]]); }
$job($p, $a, ['kind' => 'image', 'status' => 'queued']); cpl_jobs_tick($p); $is('the reference survives for the next image', crf_of((int)cpl_item($a)['media_raw'][0])['hero'] ?? '', 'a key');
echo $bad ? "$bad of $n failed\n" : "cplan: all $n passed\n"; exit($bad ? 1 : 0);
