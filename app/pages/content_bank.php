<?php
/* مخزون المحتوى: المنشورات المعتمدة من خطط المحتوى - أرفق صورة، انسخ البرومبتات، جدول فردي أو جماعي، طابور، أو نشر الآن */
$wid = (int)ws('id');
$J = function (array $d, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)); };
$zerr = null; $z = zernio_or_null($zerr);
const CB_QUEUE_ERR = 'مش ممكن إضافة المنشور للطابور: الشركة لسه مالهاش مواعيد طابور محددة، أو الحساب مش مصرّح له. حدّد مواعيد الطابور الأول من صفحة «مواعيد الطابور»، أو اختر «جدولة» لوقت محدد.';
/** مصغّرات ملفات المنشور. الملف المحذوف أو الذي في السلة نوعه gone: يظهر كناقص بدل صورة مكسورة */
function cb_thumbs(array $ms, ?array $mime = null): array
{
    $wid = (int)ws('id');
    return array_map(function ($m) use ($wid, $mime) {
        if ($mime !== null) $mt = $mime[(int)$m] ?? null; else { $md = media_get($wid, (int)$m); $mt = $md && empty($md['deleted_at']) ? (string)$md['mime'] : null; }
        return ['id' => (int)$m, 'thumb' => url('media', ['file' => $m, 'thumb' => 1]), 'url' => url('media', ['file' => $m]), 'kind' => $mt === null ? 'gone' : media_kind($mt)];
    }, $ms);
}
/** يجهز منشورات المخزون للعرض: مصغّراتها، وخطأ الطابور بلغة القارئ */
function cb_ready(array $items, ?array $mime, $z): array
{
    foreach ($items as &$it) { $it['media'] = cb_thumbs($it['media_ids'], $mime); if (trim((string)($it['pub_error'] ?? '')) !== '') { $it['pub_error'] = note_text($it['pub_error']); $qe = CB_QUEUE_ERR; if (in_array(mb_strtolower(trim((string)$it['pub_error'])), cpl_words($qe), true)) $it['pub_error'] = t($qe); /* الخطأ محفوظ بلغة من نشر؛ يُعرض بلغة القارئ */ } } unset($it);
    // خطأ «لا مواعيد للطابور» يزول وحده بعد تحديد المواعيد، ويُذكر سببه الحقيقي ما دام قائمًا
    $qErr = array_filter($items, function ($i) { return trim((string)($i['pub_error'] ?? '')) === t(CB_QUEUE_ERR); });
    if ($qErr) {
        $has = null; try { if ($z && ($zp = zernio_profile())) { $has = false; foreach (pub_queues($z, (string)$zp) as $qq) if (!empty($qq['slots']) && ($qq['active'] ?? true)) $has = true; } } catch (Throwable $e) { error_log('bank queue: ' . $e->getMessage()); }
        foreach ($qErr as $k => $i) if ($has !== null) $items[$k]['pub_error'] = $has ? '' : t('لم يُضف إلى الطابور لأن الشركة لم تحدد مواعيد النشر بعد. حددها من صفحة «مواعيد الطابور» ثم أعد الإضافة، أو اختر «جدولة».');
    }
    return $items;
}
/** ما تحتاجه البطاقة: بداية النص والوسائط. النص الكامل والبرومبتات تُطلب عند الفتح أو النسخ */
function cb_lite(array $items): array
{
    return array_map(function ($i) {
        $has = ['linkedin' => 1]; foreach (['x', 'image_prompt', 'video_prompt'] as $k) if (trim((string)$i[$k]) !== '') $has[$k] = 1; if ($i['carousel']) $has['carousel'] = count($i['carousel']);
        return array_intersect_key($i, array_flip(['id', 'plan_id', 'seq', 'status', 'headline', 'media', 'media_id', 'updated_at', 'scheduled_at', 'pub_error', 'qc'])) + ['topic' => ['title' => (string)($i['topic']['title'] ?? '')], 'linkedin' => mb_substr((string)$i['linkedin'], 0, 300), 'x' => mb_substr((string)$i['x'], 0, 150), 'has' => $has, 'lite' => 1];
    }, $items);
}
/** مع تفعيل موافقة المدير: تعديل منشور معتمد لمن يدير المنشورات فقط، وإلا نُشر ما لم يوافق عليه المدير */
function cb_locked(): bool { return setting('post_approval_' . (int)ws('id'), '0') === '1' && !can('posts.manage'); }
$fxd = getenv('UI_FIXTURES'); if ($fxd && is_file($fxd . '/cb_fake_z.php')) $z = require $fxd . '/cb_fake_z.php'; // اختبارات بس: مفيش نشر حقيقي

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($_POST as $pv) if (is_array($pv)) $J(['ok' => false, 'error' => t('إحدى الخانات وصلت بصيغة غير صحيحة. حدّث الصفحة وأعد المحاولة.')], 422); // كل خانات هذه الصفحة نصوص
    $a = (string)($_POST['action'] ?? '');
    try {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)json_decode((string)($_POST['ids'] ?? '[]'), true)))));
        if (in_array($a, ['media', 'edit', 'clrerr'], true) && cb_locked()) $J(['ok' => false, 'error' => t('هذا المنشور وافق عليه المدير، وتعديله متاح لمن يملك صلاحية إدارة المنشورات.')], 403);
        if (in_array($a, ['back', 'publish', 'spread'], true) && !$ids) $J(['ok' => false, 'error' => t('حدّد منشورًا واحدًا على الأقل.')], 422);
        if (in_array($a, ['publish', 'spread'], true) && !can('posts.create')) $J(['ok' => false, 'error' => t('ليست لديك صلاحية نشر المنشورات. اطلبها من مالك الشركة.')], 403);
        if ($a === 'hfw_save' && !can('posts.manage')) $J(['ok' => false, 'error' => t('هذا الإجراء متاح لمن يملك صلاحية إدارة المنشورات.')], 403);
        if ($a === 'hfw_run' && !can('ai.use')) $J(['ok' => false, 'error' => t('هذا الإجراء يحتاج صلاحية استخدام الذكاء الاصطناعي.')], 403);
        if ($a === 'clrerr') { $it = cpl_item((int)($_POST['id'] ?? 0)); if (!$it || !in_array($it['status'], ['approved', 'scheduled', 'queued', 'publishing', 'published'], true)) $J(['ok' => false, 'error' => t('هذا المنشور لم يعد في المخزون. حدّث الصفحة.')], 404); db()->prepare('UPDATE cp_items SET pub_error = NULL WHERE id = ? AND workspace_id = ?')->execute([(int)($_POST['id'] ?? 0), $wid]); $J(['ok' => true]); }
        if ($a === 'one') { $it = cpl_item((int)($_POST['id'] ?? 0)); if (!$it || $it['status'] !== 'approved') $J(['ok' => false, 'error' => t('هذا المنشور لم يعد في المخزون. حدّث الصفحة.')], 404); $J(['ok' => true, 'item' => array_intersect_key($it, array_flip(['topic', 'linkedin', 'x', 'headline', 'image_prompt', 'video_prompt', 'carousel', 'rev']))]); }
        if ($a === 'boards') { $id = (string)($_POST['acc'] ?? ''); $mine = $z ? array_filter(acc_filter($z->accounts(zernio_profile())), function ($x) use ($id) { return (string)$x['_id'] === $id && $x['platform'] === 'pinterest'; }) : []; if (!$mine) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 404);
            $J(['ok' => true, 'boards' => array_map(function ($b) { return ['id' => (string)($b['id'] ?? ''), 'name' => (string)($b['name'] ?? $b['id'] ?? '')]; }, pub_pinterest_boards($z, $id))]); }
        if ($a === 'sync') { session_write_close(); $n = 0; if ($z) { try { $n = cpl_sync_posts($z); } catch (ZernioException $e) { error_log('bank sync: ' . $e->getMessage()); } } $J(['ok' => true, 'n' => $n]); }
        if ($a === 'hfw_save') { $o = hfw_save_orgs((string)($_POST['orgs'] ?? '')); $J(['ok' => true, 'orgs' => $o]); }
        if ($a === 'hfw_run') { session_write_close(); @set_time_limit(180); $r = hfw_tick(true); if (!empty($r['error'])) $J(['ok' => false, 'error' => $r['error']]); $J(['ok' => true, 'events' => (int)($r['events'] ?? 0), 'posts' => (int)$r['posts'], 'plan' => (int)setting('hfw_plan_' . $wid, '0')]); }
        if ($a === 'media' || $a === 'edit') { $it = cpl_item((int)($_POST['id'] ?? 0)); if (!$it) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 404);
            if (($it['status'] ?? '') !== 'approved') $J(['ok' => false, 'error' => t('لا يمكن تعديل منشور جُدول أو نُشر.')], 403);
            if (!cpl_mine(cpl_plan($it['plan_id']))) $J(['ok' => false, 'error' => t('هذه الخطة أنشأها زميل لك. يعدّلها هو أو من يملك صلاحية إدارة المنشورات.')], 403); }
        if ($a === 'media') { // يضيف ملفًا (أو يشيل واحدًا) - لحد 10 لكل منشور. الدمج بيتم جوه قفل على آخر حالة، فرفعان متزامنان ما يضيّعوش بعض
            if (isset($_POST['order'])) { $or = array_values(array_map('intval', array_filter((array)json_decode((string)$_POST['order'], true), 'is_scalar')));
                $ms = cpl_item_lock($it['id'], function () use ($it, $or) { $cur = cpl_item($it['id']); $x = $cur['media_ids'] ?? []; $y = $or; sort($x); sort($y); if (!$cur || $cur['status'] !== 'approved' || $x !== $y) throw new RuntimeException(t('تغيّرت ملفات المنشور من مكان آخر. حدّث الصفحة.')); cpl_save_item($cur['id'], ['media_ids' => $or]); return $or; }); }
            elseif (isset($_POST['remove'])) { if (!in_array((int)$_POST['remove'], $it['media_ids'], true)) $J(['ok' => false, 'error' => t('هذا الملف لم يعد مرفقًا بالمنشور. حدّث الصفحة.')], 404); $ms = cpl_media_change($it['id'], [], (int)$_POST['remove']); }
            elseif (isset($_POST['uploadId'])) { // ملف أكبر من حد الخادم يصل على قطع
                if (count($it['media_ids']) >= 10) $J(['ok' => false, 'error' => t('حتى 10 ملفات لكل منشور.')], 422);
                $ck = cp_chunk_take(); if (isset($ck['error'])) $J(['ok' => false, 'error' => $ck['error']], $ck['code']); if (!$ck['file']) $J(['ok' => true, 'done' => false]);
                @set_time_limit(300); $mt = (string)@mime_content_type($ck['file']);
                if (!preg_match('~^(image|video)/~', $mt) || !isset(media_types()[$mt])) { @unlink($ck['file']); $J(['ok' => false, 'error' => t('أرفق صورة أو فيديو فقط.')], 422); }
                try { $row = media_store_path($wid, $ck['file'], in_str($_POST, 'filename', 180) ?: 'file', $mt, 'Content bank'); } finally { @unlink($ck['file']); }
                $ms = cpl_media_change($it['id'], [(int)$row['id']]);
            }
            elseif (!empty($_FILES['file']['name'])) {
                if (count($it['media_ids']) >= 10) $J(['ok' => false, 'error' => t('حتى 10 ملفات لكل منشور.')], 422);
                $tmp = (string)($_FILES['file']['tmp_name'] ?? ''); if ($tmp !== '' && is_uploaded_file($tmp) && !preg_match('~^(image|video)/~', (string)@mime_content_type($tmp))) $J(['ok' => false, 'error' => t('أرفق صورة أو فيديو فقط.')], 422); // قبل الحفظ في المكتبة
                $row = media_store_upload($wid, $_FILES['file'], 'Content bank'); $ms = cpl_media_change($it['id'], [(int)$row['id']]);
            } else $J(['ok' => false, 'error' => t('لم يصل الملف. قد يكون أكبر من الحد المسموح.')], 422);
            log_activity('content_bank.media', '#' . $it['id'] . (isset($_POST['order']) ? ' ~' : (isset($_POST['remove']) ? ' -' : ' +')));
            $J(['ok' => true, 'media' => cb_thumbs($ms)]);
        }
        if ($a === 'edit') { // تعديل نصوص المنشور من النافذة. rev = بصمة النسخة التي فتحها المستخدم
            $f = []; foreach (['linkedin', 'x', 'ig', 'headline', 'image_prompt', 'video_prompt'] as $k) if (array_key_exists($k, $_POST)) $f[$k] = (string)$_POST[$k];
            if (isset($_POST['carousel'])) { $car = json_decode((string)$_POST['carousel'], true); $old = (array)($it['carousel'] ?: []); // النافذة تعدّل الشرائح نفسها ولا تغيّر عددها
                if (!is_array($car) || array_values($car) !== $car || count($car) !== count($old)) $J(['ok' => false, 'error' => t('وصلت شرائح الكاروسيل ناقصة، فلم يُحفظ شيء. حدّث الصفحة وأعد المحاولة.')], 422);
                foreach ($car as $i => $s) if (!is_array($s) || !is_string($s['title'] ?? null) || (trim($s['title']) === '' && trim((string)($old[$i]['title'] ?? '')) !== '')) $J(['ok' => false, 'error' => t('الشريحة %s بلا عنوان. اكتب عنوانًا لكل شريحة.', $i + 1)], 422);
                $f['carousel'] = $car; }
            $new = cpl_item_lock($it['id'], function () use ($it, $f) {
                $cur = cpl_item($it['id']); if (!$cur || $cur['status'] !== 'approved') throw new RuntimeException(t('لا يمكن تعديل منشور جُدول أو نُشر.'));
                if (isset($_POST['rev']) && (string)$_POST['rev'] !== $cur['rev']) throw new RuntimeException(t('عُدّل هذا المنشور من مكان آخر بعد أن فتحته. انسخ تعديلك، ثم حدّث الصفحة وأعد المحاولة.'));
                if (isset($f['ig'], $_POST['ig0']) && str_replace("\r\n", "\n", (string)$_POST['ig0']) !== (string)($cur['topic']['ig'] ?? '')) throw new RuntimeException(t('عُدّل هذا المنشور من مكان آخر بعد أن فتحته. انسخ تعديلك، ثم حدّث الصفحة وأعد المحاولة.')); // نص إنستغرام خارج البصمة
                if ($f) cpl_save_item($cur['id'], $f); return cpl_item($cur['id']);
            });
            if ($f) log_activity('content_bank.edit', '#' . $it['id'] . ' ' . implode(',', array_keys($f)));
            $new['qc'] = cpl_qc($new, cpl_opts(cpl_plan($new['plan_id']) ?: ['opts' => '']));
            $J(['ok' => true, 'item' => array_intersect_key($new, array_flip(['topic', 'linkedin', 'x', 'headline', 'image_prompt', 'video_prompt', 'carousel', 'rev', 'qc', 'updated_at']))]);
        }
        if ($a === 'back') {
            if (!can('posts.manage')) $J(['ok' => false, 'error' => t('اعتماد المنشورات ورفضها واستيراد الملفات متاح لمن يملك صلاحية إدارة المنشورات.')], 403);
            $pdo = db(); $done = []; $pdo->beginTransaction(); // استعلامان مهما كان العدد، والقفل يمنع إرجاع ما بدأ نشره في اللحظة نفسها
            try { foreach (array_chunk($ids, 500) as $ch) { $q = $pdo->prepare('SELECT id FROM cp_items WHERE workspace_id = ? AND status = "approved" AND linkedin IS NOT NULL AND TRIM(linkedin) <> "" AND id IN (' . implode(',', array_fill(0, count($ch), '?')) . ') FOR UPDATE'); $q->execute(array_merge([$wid], $ch)); $got = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)); if ($got) { cpl_set_status($got, 'draft'); $done = array_merge($done, $got); } } $pdo->commit(); }
            catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; } $n = count($done);
            if ($n) log_activity('content_bank.back', implode(',', array_slice($done, 0, 60)));
            $J(['ok' => true, 'n' => $n, 'ids' => $done]);
        }
        if ($a === 'spread') {
            $h = array_map(function ($k, $d) { $v = trim((string)($_POST[$k] ?? $d)); return ctype_digit($v) ? (int)$v : -1; }, ['from', 'to'], ['9', '21']);
            $fill = ($_POST['mode'] ?? '') === 'fill'; $bk = 'cb_busy_' . $wid . '_' . (int)(current_user()['id'] ?? 0); $bc = $_SESSION[$bk] ?? null; $busy = is_array($bc) && $bc[0] > time() - 60 ? $bc[1] : null;
            if ($busy === null && $z) { try { $busy = cpl_busy($z); $_SESSION[$bk] = [time(), $busy]; } catch (Throwable $e) { error_log('bank busy: ' . $e->getMessage()); } }
            if ($fill && $busy === null) $J(['ok' => false, 'error' => t('تعذر قراءة المنشورات المجدولة، فلا نعرف الأيام الفارغة. حاول بعد قليل.')], 502);
            $ts = $fill ? cpl_fill((string)($_POST['start'] ?? ''), count($ids), $busy) : cpl_spread((string)($_POST['start'] ?? ''), (int)($_POST['every'] ?? 24), count($ids), $h[0], $h[1]);
            if ($ts && end($ts) > (new DateTime('+1 year', new DateTimeZone(site_timezone())))->format('Y-m-d\TH:i:s')) $J(['ok' => false, 'error' => t('آخر موعد بعد أكثر من سنة. قرّب البداية أو قلّل الفاصل.')], 422);
            $mo = array_flip(array_map(fn($x) => substr($x, 0, 7), $ts)); $J(['ok' => true, 'times' => $ts, 'busy' => $busy === null ? null : (object)array_filter($busy, fn($k) => isset($mo[substr($k, 0, 7)]), ARRAY_FILTER_USE_KEY)]);
        }
        if ($a === 'clash') { // منشور آخر على الحساب نفسه في الدقيقة نفسها. تعذّر القراءة لا يوقف الجدولة
            $bk = 'cb_busy_' . $wid . '_' . (int)(current_user()['id'] ?? 0); $bc = $_SESSION[$bk] ?? null; $busy = is_array($bc) && $bc[0] > time() - 60 ? $bc[1] : null;
            if ($busy === null && $z) { try { $busy = cpl_busy($z); $_SESSION[$bk] = [time(), $busy]; } catch (Throwable $e) { error_log('bank clash: ' . $e->getMessage()); } }
            $arr = function (string $k) { return array_slice(array_map('strval', array_filter((array)json_decode((string)($_POST[$k] ?? '[]'), true), 'is_scalar')), 0, 400); };
            $J(['ok' => true, 'hit' => array_slice(array_map(function ($h) { return ['t' => substr($h[0], 8, 2) . '/' . substr($h[0], 5, 2) . '/' . substr($h[0], 0, 4) . ' ' . substr($h[0], 11, 5), 'x' => $h[1]]; }, cpl_clash($busy ?? [], $arr('times'), $arr('accounts'))), 0, 5)]);
        }
        if ($a === 'publish') {
            if (!$z) $J(['ok' => false, 'error' => $zerr ?: t('اربط حساب النشر أولًا.')], 409);
            if (setting('post_approval_' . $wid, '0') === '1' && !can('posts.manage')) $J(['ok' => false, 'error' => t('المنشورات تحتاج موافقة المدير؛ النشر من المخزون متاح للمدير فقط.')], 403);
            $type = (string)($_POST['type'] ?? ''); if (!in_array($type, ['now', 'queue', 'schedule'], true)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
            $accs = array_values(array_filter(array_map('strval', array_filter((array)json_decode((string)($_POST['accounts'] ?? '[]'), true), 'is_scalar')))); if (!$accs) $J(['ok' => false, 'error' => t('اختر حسابًا واحدًا على الأقل.')], 422);
            if (count($ids) > 60) $J(['ok' => false, 'error' => t('حدّد 60 منشورًا على الأكثر في المرة الواحدة.')], 422);
            unset($_SESSION['cb_busy_' . $wid . '_' . (int)(current_user()['id'] ?? 0)]); session_write_close(); ignore_user_abort(true); /* لو النت فصل بعد الضغط، النشر يكمل والنتيجة تظهر بعد التحديث */ @set_time_limit(60 + 10 * count($ids));
            $times = (array)json_decode((string)($_POST['times'] ?? '[]'), true);
            $times = array_slice(array_values($times), 0, count($ids)); if ($type === 'schedule' && count($times) < count($ids)) $J(['ok' => false, 'error' => t('الموعد غير صحيح.')], 422);
            if ($type === 'schedule') { $tz = new DateTimeZone(site_timezone()); foreach ($times as $tm) { $d = DateTime::createFromFormat('Y-m-d\TH:i:s', (string)$tm, $tz); if (!$d || $d < new DateTime('now', $tz)) $J(['ok' => false, 'error' => t('اختر موعدًا في المستقبل.')], 422); if ($d > new DateTime('+1 year', $tz)) $J(['ok' => false, 'error' => t('الموعد بعد أكثر من سنة. راجع السنة ثم أعد المحاولة.')], 422); } }
            $used = []; $res = cpl_publish($z, $ids, $accs, $type, array_values($times), $used, array_filter((array)json_decode((string)($_POST['opt'] ?? '{}'), true), 'is_array'), preg_match('/^[\w-]{1,64}$/', in_str($_POST, 'queue', 70)) ? in_str($_POST, 'queue', 70) : '');
            if ($used) save_setting('cb_accounts_' . $wid . '_' . (int)(current_user()['id'] ?? 0), json_encode($used)); // بعد التحقق: الحسابات الصحيحة وحدها
            $J(['ok' => true, 'results' => $res]);
        }
    } catch (Throwable $e) { if ($e instanceof PDOException || $e instanceof Error) { error_log('content_bank: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('حصلت مشكلة. حاول مرة أخرى.')], 500); } $J(['ok' => false, 'error' => pub_err_text($e->getMessage())], 422); }
    $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
}

// المخزون = المنشورات الجاهزة بس. أول ما يتجدول أو يتحط في الطابور أو يتنشر، يسيب المخزون ويتعامل معاملة المنشور العادي (في صفحة المنشورات/التقويم).
if (($_GET['ajax'] ?? '') === 'list') { session_write_close(); $f = []; foreach (['plan', 'q', 'ty', 'so'] as $k) $f[$k] = is_string($_GET[$k] ?? '') ? (string)($_GET[$k] ?? '') : '';
    $bk = cpl_bank($f, max(0, (int)($_GET['off'] ?? 0))); $J(['ok' => true, 'items' => cb_lite(cb_ready($bk['items'], $bk['mime'], $z)), 'total' => $bk['total'], 'n' => $bk['n'], 'nom' => $bk['nom'], 'bad' => $bk['bad']]); }
$bk = cpl_bank([]); $items = cb_lite(cb_ready($bk['items'], $bk['mime'], $z));
$inBank = array_flip($bk['plans']); $plans = []; if ($inBank) { $pq = db()->prepare('SELECT id, name FROM cp_plans WHERE workspace_id = ? AND id IN (' . implode(',', array_keys($inBank)) . ') ORDER BY id DESC'); $pq->execute([$wid]); foreach ($pq->fetchAll() as $p) $plans[(int)$p['id']] = (string)$p['name']; }
$accounts = [];
$accK = 'cb_acc_' . $wid; $accC = $_SESSION[$accK] ?? null;
if ($z && is_array($accC) && !empty($accC[1]) && ($accC[0] ?? 0) > time() - 60 && !isset($_GET['fresh'])) $accounts = $accC[1];
elseif ($z) { try { foreach (acc_filter($z->accounts(zernio_profile())) as $a) if (ps_can_post((string)$a['platform'])) $accounts[] = ['id' => (string)$a['_id'], 'platform' => (string)$a['platform'], 'name' => (string)($a['displayName'] ?? $a['username'] ?? $a['platform']), 'down' => ($a['isActive'] ?? true) && empty($a['needsReconnection']) ? 0 : 1]; if (session_status() === PHP_SESSION_ACTIVE) $_SESSION[$accK] = [time(), $accounts]; } catch (Throwable $e) { $zerr = pub_err_text($e->getMessage()); } }
render(t('مخزون المحتوى'), 'content_bank', function () use ($bk, $items, $plans, $accounts, $zerr, $wid, $z) {
    $saved = json_decode((string)setting('cb_accounts_' . $wid . '_' . (int)(current_user()['id'] ?? 0), '[]'), true) ?: [];
    $T = [
        'all' => t('تحديد الكل'), 'pdf' => t('تنزيل PDF للينكدإن'), 'clearSel' => t('إلغاء التحديد'), 'sel' => t('%s محدد'), 'now' => t('انشر الآن'), 'queue' => t('أضف للطابور'), 'sched' => t('جدولة'), 'back' => t('إرجاع للمراجعة'), 'attach' => t('أرفق صورة/فيديو'), 'moreM' => t('+ صورة أو فيديو'), 'bulkAttach' => t('أرفق صورًا للمحدد بالترتيب'), 'bulkDone' => t('تم إرفاق %s ملف.'), 'bulkNone' => t('حدّد أولًا العناصر التي تريد الرفع لها.'), 'bulkExtra' => t('اخترت %s ملف، والمحدد %s عنصر. الملفات الزائدة لن تُرفع. هل تتابع؟'), 'carNote' => t('للكاروسيل: أرفق الصور الخمس بالترتيب.'), 'change' => t('غيّر'), 'remove' => t('إزالة'),
        'upBig' => t('الملف أكبر من الحد (1 جيجا).'), 'design' => t('صمّم الصورة'), 'copy' => t('نسخ'), 'copied' => t('تم النسخ'), 'img' => t('برومبت الصورة'), 'vid' => t('برومبت الفيديو'), 'car' => t('الكاروسيل'), 'li' => t('النص الطويل'), 'x' => t('النص القصير'), 'selOne' => t('تحديد: %s'), 'atOne' => t('إرفاق ملف: %s'), 'noT' => t('منشور بلا عنوان'), 'badN' => t('فشل نشرها (%s)'), 'saveKey' => t('Ctrl+Enter للحفظ'), 'long' => t('الإرسال يستغرق نحو %s دقيقة. أبقِ الصفحة مفتوحة حتى ينتهي.'), 'far' => t('الموعد بعد أكثر من سنة. راجع السنة ثم أعد المحاولة.'), 'bulkMap' => t('سيُرفق كل ملف بالمنشور المقابل له:'), 'partFail' => t('توقف الإرسال قبل اكتماله: %s من المحدد لم يُرسَل.'), 'sameTime' => t('كل المنشورات المحددة ستأخذ الموعد نفسه بالدقيقة. للتوزيع اختر «وزّع على مواعيد».'), 'backAsk' => t('إرجاع المحدد (%s) إلى المراجعة؟ يخرج من المخزون ويعود مسودة في خطته.'), 'rmAsk' => t('إزالة هذا الملف من المنشور؟'), 'uploading' => t('جارٍ الرفع…'), 'upCut' => t('انقطع الاتصال: رُفع %s ولم يُرفع %s. أعد إرفاق الباقي.'), 'discard' => t('لديك تعديلات غير محفوظة. هل تغلق دون حفظ؟'), 'copyFail' => t('تعذّر النسخ. حدّد النص وانسخه يدويًّا.'), 'cnt' => t('العدد: %s'), 'clear' => t('مسح التصفية'), 'more' => t('عرض المزيد (%s)'), 'tImg' => t('صورة'), 'tVid' => t('فيديو'), 'tText' => t('نص فقط'), 'qcT' => t('تنبيهات الجودة'), 'hide' => t('إخفاء'), 'openFull' => t('فتح بالحجم الكامل'), 'qc' => t('تنبيهات جودة: %s'),
        'hl' => t('العنوان'), 'saved' => t('تم الحفظ ✓'), 'editBtn' => t('تعديل'), 'viewBtn' => t('عرض'), 'close' => t('إغلاق'), 'cancel' => t('إلغاء'), 'save2' => t('حفظ التعديلات'),
        's_approved' => t('جاهز'), 's_scheduled' => t('مجدول %s'), 'ttP' => t('اختر من يشاهد المنشور على تيك توك قبل النشر.'), 'ttC' => t('لا يُنشر على تيك توك دون الإقرار بمراجعة الفيديو وموافقته سياسات تيك توك.'), 'black' => t('هذا الموعد في وقت منعت الشركة النشر فيه.'), 's_queued' => t('في الطابور'), 's_publishing' => t('قيد النشر'), 'ig' => t('نص إنستغرام'), 'igHint' => t('يُنشر على إنستغرام بدل النص الطويل، وعلى ثريدز إن لم يزد على 500 حرف. اتركه فارغًا ليُنشر النص المعتاد.'), 'igOld' => t('غيّرت النص الطويل ولم تغيّر نص إنستغرام، فسيُنشر على إنستغرام نصه الحالي كما هو. هل تحفظ؟'), 'wait' => t('أُرسل للنشر: %s. تظهر النتيجة هنا بعد أن تؤكدها المنصات.'), 's_published' => t('تم النشر'),
        'accounts' => t('الحسابات'), 'qBlk' => t('مواعيد من الطابور «%s» تقع في أوقات منعت الشركة النشر فيها: %s. قد يُنشر فيها بعض المنشورات.'), 'qTo' => t('الطابور: %s'), 'qDef' => t('%s (الأساسي)'), 'noAcc' => t('اختر حسابًا واحدًا على الأقل.'), 'askNow' => t('نشر المحدد (%s) الآن على: %s؟'), 'selHid' => t('%s محدد، منها %s خارج العرض'), 'hidAsk' => t('التحديد يشمل منشورات خارج العرض الحالي: %s.'), 'carNo' => t('كاروسيل بلا صور، فسيُنشر نصه فقط دون الشرائح: %s. ولّد صور الشرائح من صفحة الخطة أو أرفقها.'), 'carGen' => t('ولّد صور الشرائح'), 'max4' => t('ينشر X وBluesky أول 4 ملفات فقط، وفي المحدد منشورات ملفاتها أكثر: %s. رتّب الأهم أولًا.'), 'clash' => t('على أحد الحسابات المختارة منشور مجدول في الدقيقة نفسها:'), 'inCmp' => t('افتح في المحرر'), 'mUp' => t('قدّم الملف %s'), 'mDn' => t('أخّر الملف %s'), 'tmList' => t('موعد كل منشور'), 'done' => t('تم: %s، فشل: %s'), 'err' => t('حصلت مشكلة. حاول مرة أخرى.'),
        'mOne' => t('موعد واحد لكل المحدد'), 'mSpread' => t('وزّع على مواعيد'), 'mFill' => t('املأ الأيام الفارغة'), 'mFillH' => t('منشور واحد في كل يوم لا منشور مجدولًا فيه، في الساعة التي تختارها.'), 'pvNew' => t('سيُضاف'), 'pvOld' => t('مجدول من قبل'), 'pvNo' => t('تعذر قراءة المجدول من قبل. المعروض مواعيد المحدد فقط.'), 'pvChg' => t('تغيرت المواعيد منذ المعاينة. راجعها ثم أكّد من جديد.'), 'pvMore' => t('ومن بعدها %s موعد، آخرها %s'), 'ws' => rp_week_start($wid), 'start' => t('البداية'), 'needStart' => t('اختر موعد البداية الأول.'), 'every' => t('كل'), 'hours' => t('ساعة'), 'days' => t('يوم'), 'window' => t('بين الساعة'), 'and' => t('و'), 'preview' => t('المواعيد المقترحة'), 'confirm' => t('جدولة المحدد (%s)'),
        'noImg' => t('بدون صورة: سيُنشر نصًا فقط. انسخ برومبت الصورة وولّدها ثم أرفقها.'), 'xNote' => t('المنصات ذات الحد القصير (X وما شابهها) تأخذ النص القصير، وباقي المنصات تأخذ النص الطويل.'), 'loadBad' => t('تعذر تحميل المنشورات. حاول مرة أخرى.'), 'offline' => t('انقطع الاتصال. لم يتغير شيء؛ حاول مرة أخرى.'), 'empty' => t('لا شيء في هذا العرض.'), 'askQueue' => t('إضافة المحدد (%s) إلى طابور النشر على: %s؟'), 'allShown' => t('تحديد المعروض (%s)'), 'gone' => t('ملف محذوف'), 'netMid' => t('انقطع الاتصال. أُرسل %s منشور، ونتيجة %s غير مؤكدة وقد يكون أُرسل. حدّث الصفحة قبل إعادة المحاولة.'), 'upStop' => t('أُوقف الرفع. رُفع %s ملف.'), 'xOver' => t('أطول من حد X'),
    ];
    ?>
    <?php $cbN = ['approved' => 0, 'scheduled' => 0, 'queued' => 0, 'publishing' => 0, 'published' => 0]; try { $cq = db()->prepare('SELECT status, COUNT(*) n FROM cp_items WHERE workspace_id = ? AND status IN ("approved","scheduled","queued","publishing","published") GROUP BY status'); $cq->execute([$wid]); foreach ($cq->fetchAll() as $r0) $cbN[(string)$r0['status']] = (int)$r0['n']; } catch (Throwable $e) {}
    $cbPrev = false; try { $cq = db()->prepare('SELECT 1 FROM cp_items WHERE workspace_id = ? AND status = "approved" AND post_id IS NOT NULL AND post_id <> "" LIMIT 1'); $cq->execute([$wid]); $cbPrev = (bool)$cq->fetchColumn(); } catch (Throwable $e) {} // في المخزون وله محاولة سابقة
    ?>
    <header class="psx-hero">
      <div class="psx-hi"><?= ui_icon('layers', 'w-6 h-6') ?></div>
      <div class="min-w-0"><p><?= e(t('المنشورات التي اعتمدتها من خطط المحتوى. ولّد الصورة من وصفها بأي أداة ثم أرفقها، واختر: نشر الآن، أو طابور، أو جدولة فردية أو موزعة.')) ?></p></div>
      <?php pa_start(); ?><div class="psx-acts"><a href="<?= e(url('content_plan')) ?>" class="btn-primary !h-10"><?= ui_icon('spark', 'w-4 h-4') ?><?= e(t('إنشاء المحتوى')) ?></a></div><?php pa_end(); ?>
    </header>
    <div class="ui-kpis mb-4">
      <?php $pv = can('posts.view'); $kb = $items ? 'button type="button"' : 'div'; $ke = $items ? 'button' : 'div'; ?>
      <<?= $kb ?> class="ui-kpi ui-st" data-kf=""><span><?= e(t('جاهز في المخزون')) ?></span><b id="cb-k1"><?= $bk['n'] ?></b></<?= $ke ?>>
      <<?= $kb ?> class="ui-kpi ui-st" data-kf="noimg"><span><?= e(t('بلا صورة أو فيديو')) ?></span><b id="cb-k2"><?= $bk['nom'] ?></b></<?= $ke ?>>
      <<?= $pv ? 'a href="' . e(url('posts', ['status' => 'scheduled'])) . '"' : 'div' ?> class="ui-kpi ui-st"><span><?= e(t('من المخزون: مجدول أو قيد النشر')) ?></span><b id="cb-k3"><?= $cbN['scheduled'] + $cbN['queued'] + $cbN['publishing'] ?></b></<?= $pv ? 'a' : 'div' ?>>
      <<?= $pv ? 'a href="' . e(url('posts', ['status' => 'published'])) . '"' : 'div' ?> class="ui-kpi ui-st"><span><?= e(t('من المخزون: تم النشر')) ?></span><b id="cb-k4"><?= $cbN['published'] ?></b></<?= $pv ? 'a' : 'div' ?>>
    </div>
    <?php ob_start(); // مراقبة الإصدارات: تحت القائمة، وأعلى الصفحة لمن فتحها بنفسه
    $hfo = hfw_orgs($wid); $hfp = (int)setting('hfw_plan_' . $wid, '0'); $hfat = (int)setting('hfw_at_' . $wid, '0'); ?>
    <?php $hfS = can('posts.manage'); $hfR = can('ai.use'); if (($hfS || $hfR) && ($hfo || isset($_GET['hf']))): ?>
    <details class="card mb-4 p-4" id="hfw"<?= isset($_GET['hf']) ? ' open' : '' ?>>
      <summary class="cursor-pointer font-bold text-ink-900 flex items-center gap-2"><?= e(t('مراقبة إصدارات Hugging Face')) ?><?php if ($hfo): ?><span class="text-xs font-medium text-emerald-700 bg-emerald-50 rounded-full px-2 py-0.5"><?= e(t('مفعّلة')) ?></span><?php endif; ?></summary>
      <p class="text-sm text-ink-500 mt-2"><?= e(t('اكتب اسم حساب شركتك على Hugging Face. كل 3 ساعات نراجع الموديلات والمساحات والبيانات، وأي إصدار جديد يتحول لمسودة منشور لينكدإن بالعربية والإنجليزية بانتظار مراجعتك. لا يُنشر شيء تلقائيًا.')) ?></p>
      <form class="mt-3 flex flex-wrap gap-2" data-hfw>
        <input name="orgs" dir="ltr" value="<?= e(implode(', ', $hfo)) ?>" placeholder="Navid-AI" aria-label="<?= e(t('حساب Hugging Face')) ?>"<?= $hfS ? '' : ' readonly' ?> class="flex-1 min-w-[200px] rounded-xl border border-ink-200 bg-white px-3 h-10 text-sm">
        <?php if ($hfS): ?><button class="btn-primary" data-hfw-save><?= e(t('حفظ')) ?></button><?php endif; ?>
        <?php if ($hfR): ?><button type="button" class="btn-ghost" data-hfw-run<?= $hfo ? '' : ' disabled' ?>><?= e(t('افحص الآن')) ?></button><?php endif; ?>
      </form>
      <p class="text-xs text-ink-500 mt-2"><?= $hfat ? e(t('آخر فحص: %s', fmt_date(date('Y-m-d H:i:s', $hfat), 'd/m/Y H:i'))) : '' ?><?php if ($hfp): ?> · <a class="link" href="<?= e(url('content_plan', ['plan' => $hfp])) ?>"><?= e(t('راجع المسودات')) ?></a><?php endif; ?></p>
    </details>
    <script<?= csp_nz() ?>>(function () { var f = document.querySelector('[data-hfw]'); if (!f) return; var U = <?= json_encode(url('content_bank')) ?>, C = <?= json_encode(csrf_token()) ?>, ER = <?= json_encode(t('حصلت مشكلة. حاول مرة أخرى.')) ?>, Q = <?= json_encode(t('الفحص الآن يكتب مسودات بالذكاء الاصطناعي ويستهلك من رصيده. هل تتابع؟')) ?>, toast = function (m, k) { if (window.fxToast) fxToast(m, k || 'success'); };
      function go(d) { var b = new FormData(); b.append('_csrf', C); Object.keys(d).forEach(function (k) { b.append(k, d[k]); }); return fetch(U, { method: 'POST', body: b, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
      f.addEventListener('submit', function (e) { e.preventDefault(); var sb = f.querySelector('[data-hfw-save]'), rb = f.querySelector('[data-hfw-run]'); if (!sb || sb.disabled) return; sb.disabled = true; go({ action: 'hfw_save', orgs: f.orgs.value }).then(function (j) { sb.disabled = false; if (!j.ok) return toast(j.error || ER, 'error'); f.orgs.value = j.orgs.join(', '); if (rb) rb.disabled = !j.orgs.length; toast(<?= json_encode(t('تم الحفظ ✓')) ?>); }).catch(function () { sb.disabled = false; toast(ER, 'error'); }); });
      var rn = f.querySelector('[data-hfw-run]'); if (rn) rn.addEventListener('click', function () { var b = this; if (!b.dataset.ok) { fxAsk(Q).then(function (y) { if (y) { b.dataset.ok = 1; b.click(); } }); return; } delete b.dataset.ok; b.disabled = true; b.textContent = <?= json_encode(t('جارٍ الفحص والكتابة…')) ?>;
        go({ action: 'hfw_run' }).then(function (j) { if (!j.ok) { b.disabled = false; b.textContent = <?= json_encode(t('افحص الآن')) ?>; return toast(j.error || ER, 'error'); }
          toast(j.posts ? <?= json_encode(t('تمت كتابة %s مسودة جديدة')) ?>.replace('%s', j.posts) : <?= json_encode(t('لا توجد إصدارات جديدة الآن')) ?>); if (j.posts && j.plan) location.href = <?= json_encode(url('content_plan')) ?> + (<?= json_encode(url('content_plan')) ?>.indexOf('?') > -1 ? '&' : '?') + 'plan=' + j.plan; else { b.disabled = false; b.textContent = <?= json_encode(t('افحص الآن')) ?>; } })
        .catch(function () { b.disabled = false; b.textContent = <?= json_encode(t('افحص الآن')) ?>; toast(ER, 'error'); }); }); })();</script>
    <?php elseif ($hfS): ?><p class="text-xs text-ink-400 mb-3"><a class="link" href="<?= e(url('content_bank', ['hf' => 1])) ?>"><?= e(t('مراقبة إصدارات Hugging Face')) ?></a></p>
    <?php endif; ?>
    <?php $hfH = ob_get_clean(); if (isset($_GET['hf'])) { echo $hfH; $hfH = ''; } ?>
    <?php if ($zerr): ?><div class="rounded-2xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 mb-4 flex flex-wrap items-center gap-2"><span class="flex-1 min-w-0"><?= e($zerr) ?></span><?php if (can('integrations.manage')): ?><a class="btn-ghost !py-1" href="<?= e(url('connectors')) ?>"><?= e(t('فتح التكاملات')) ?></a><?php endif; ?></div><?php endif; ?>
    <?php $rv = []; $rvN = 0; try { $rq = db()->prepare('SELECT id, topic, linkedin, status, post_id, pub_error FROM cp_items WHERE workspace_id = ? AND status IN ("scheduled","queued","publishing","published") AND pub_error IS NOT NULL AND pub_error <> "" ORDER BY updated_at DESC, id DESC LIMIT 50'); $rq->execute([$wid]); $rv = $rq->fetchAll(); } catch (Throwable $e) { error_log('bank review: ' . $e->getMessage()); }
    if ($rv): // غادرت المخزون ولم تكتمل على كل المنصات: يبقى السبب ظاهرًا حتى يراجعه أحد ?>
    <details class="card p-4 mb-4 cb-rv" id="cb-rv"><summary class="cursor-pointer font-bold text-ink-900 text-base"><?= e(t('يحتاج مراجعة')) ?> <span class="cb-rvn" id="cb-rvn"><?= count($rv) ?></span></summary>
      <p class="text-sm text-ink-500 mt-1"><?= e(t('أُرسلت هذه المنشورات ولم تكتمل على كل المنصات. راجع السبب، ثم أكمل من صفحة المنشورات.')) ?></p>
      <ul><?php foreach ($rv as $r0): $tt = (string)((json_decode((string)$r0['topic'], true) ?: [])['title'] ?? ''); if ($tt === '') $tt = mb_substr(trim((string)$r0['linkedin']), 0, 90); ?><li data-rv="<?= (int)$r0['id'] ?>"><div class="min-w-0 flex-1"><b dir="auto"><?= e($tt) ?></b><small dir="auto"><?= e(note_text($r0['pub_error'])) ?></small></div>
        <?php if (can('posts.view')): ?><a class="btn-ghost !py-1.5" href="<?= e((string)$r0['post_id'] !== '' && can('posts.create') ? url('post_edit', ['id' => (string)$r0['post_id']]) : url('posts')) ?>"><?= e(t('افتح المنشور')) ?></a><?php endif; ?><button type="button" class="btn-ghost !py-1.5" data-rvok><?= e(t('تمت المراجعة')) ?></button></li><?php endforeach; ?></ul></details>
    <?php endif; ?>
    <p id="cb-synced" class="cb-synced" role="status" hidden><span><?= e(t('تغيّرت حالة منشورات بعد فحصها لدى المنصات.')) ?></span><button type="button" class="link"><?= e(t('اعرض الجديد')) ?></button></p>
    <?php if (!$items): ?><div class="card"><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('layers', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e(t('المخزون فارغ')) ?></div><div class="ds-state-text"><?= e(t('اكتب خطة محتوى واعتمد منها منشورات، لتجدها هنا جاهزة للنشر والجدولة.')) ?></div><div class="ds-state-actions"><a class="btn-primary" href="<?= e(url('content_plan')) ?>"><?= e(t('إنشاء المحتوى')) ?></a></div></div></div>
    <?php else: ?>
    <div class="flex flex-wrap items-center gap-2 mb-4 text-sm">
      <?php if (count($plans) > 1): ?><select id="cb-plan" aria-label="<?= e(t('الخطة')) ?>" class="input !mt-0 !py-2 !w-auto max-w-full sm:max-w-[18rem]"><option value=""><?= e(t('كل الخطط')) ?></option><?php foreach ($plans as $id => $n): ?><option value="<?= $id ?>"><?= e($n) ?></option><?php endforeach; ?></select><?php endif; ?>
      <span class="relative flex-1 min-w-[12rem]"><span class="absolute inset-y-0 start-3 flex items-center text-ink-400"><?= ui_icon('search', 'w-4 h-4') ?></span><input id="cb-q" type="search" aria-label="<?= e(t('ابحث في النصوص…')) ?>" class="input !mt-0 !py-2 ps-10 w-full" placeholder="<?= e(t('ابحث في النصوص…')) ?>"></span>
      <select id="cb-type" class="input !mt-0 !py-2 !w-auto" aria-label="<?= e(t('فلترة حسب النوع')) ?>" title="<?= e(t('فلترة حسب النوع')) ?>">
        <option value=""><?= e(t('كل الأنواع')) ?></option>
        <option value="img"><?= e(t('فيه صورة مرفقة')) ?></option>
        <option value="noimg"><?= e(t('بدون صورة')) ?></option>
        <option value="vid"><?= e(t('فيه فيديو')) ?></option>
        <option value="car"><?= e(t('فيه كاروسيل')) ?></option>
        <option value="text"><?= e(t('نص فقط')) ?></option>
        <option value="err"<?= $bk['bad'] ? '' : ' hidden' ?>><?= e(t('فشل نشرها (%s)', $bk['bad'])) ?></option>
      </select>
      <select id="cb-sort" class="input !mt-0 !py-2 !w-auto" aria-label="<?= e(t('الترتيب')) ?>"><option value=""><?= e(t('ترتيب الخطة')) ?></option><option value="new"><?= e(t('الأحدث تحديثًا')) ?></option><option value="old"><?= e(t('الأقدم تحديثًا')) ?></option><option value="nomedia"><?= e(t('بلا صورة أولًا')) ?></option><option value="title"><?= e(t('حسب العنوان')) ?></option></select>
      <span id="cb-cnt" class="text-xs text-ink-500 whitespace-nowrap"></span>
      <button type="button" id="cb-all" class="btn-ghost !py-2 text-sm whitespace-nowrap"><?= e(t('تحديد الكل')) ?></button>
    </div>
    <div id="cb-bar" role="toolbar" aria-label="<?= e(t('إجراءات المنشورات المحددة')) ?>" class="hidden sticky top-2 z-10 card p-3 mb-3 space-y-2 text-sm">
      <div class="flex flex-wrap items-center gap-2 cb-r1"><b id="cb-n" role="status"></b><button type="button" id="cb-selx" class="link text-xs"><?= e($T['clearSel']) ?></button><span class="flex-1"></span>
        <button type="button" data-do="now" class="btn-ghost !py-1.5"><?= e($T['now']) ?></button><button type="button" data-do="queue" class="btn-ghost !py-1.5"><?= e($T['queue']) ?></button><button type="button" data-do="sched" class="btn-primary !py-1.5"><?= e($T['sched']) ?></button><button type="button" id="cb-opt" class="btn-ghost !py-1.5" aria-expanded="false" aria-controls="cb-bar"><?= e(t('خيارات أخرى')) ?></button><button type="button" data-do="back" class="btn-ghost !py-1.5"><?= e($T['back']) ?></button><label class="btn-ghost !py-1.5 cursor-pointer cb-fl relative" title="<?= e(t('اختر صورًا كثيرة مرة واحدة: الأولى للمنشور الأول المحدد، والثانية للثاني، وهكذا.')) ?>"><input id="cb-bulk" type="file" accept="image/*,video/*" multiple class="sr-only"><?= e($T['bulkAttach']) ?></label></div>
      <div class="flex flex-wrap items-center gap-2 cb-r2"><span class="text-ink-500"><?= e($T['accounts']) ?>:</span>
        <?php foreach ($accounts as $a): if (!empty($a['down'])): ?><span class="inline-flex items-center gap-1.5 rounded-full border border-dashed border-amber-200 bg-amber-50 text-amber-900 px-3 py-1.5"><?= platform_icon($a['platform'], 'w-3.5 h-3.5') ?><?= e($a['name']) ?> · <?php if (can('accounts.manage') || can('integrations.manage')): ?><a class="underline" href="<?= e(url('accounts')) ?>"><?= e(t('أعد الربط')) ?></a><?php else: ?><?= e(t('يحتاج إعادة ربط')) ?><?php endif; ?></span><?php continue; endif; ?><label class="cb-acc-lbl inline-flex items-center gap-1.5 rounded-full border border-ink-200 px-3 py-1.5"><input type="checkbox" class="cb-acc sr-only" value="<?= e($a['id']) ?>" data-pf="<?= e($a['platform']) ?>" <?= in_array($a['id'], $saved, true) ? 'checked' : '' ?>><?= platform_icon($a['platform'], 'w-3.5 h-3.5') ?><?= e($a['name']) ?></label><?php endforeach; ?>
        <label id="cb-qsel" class="hidden inline-flex items-center gap-1.5"><span class="text-ink-500"><?= e(t('الطابور')) ?>:</span><select class="input !mt-0 !py-1.5 !w-auto max-w-full"></select></label>
        <span class="text-xs text-ink-400 cb-xnote"><?= e($T['xNote']) ?></span></div>
      <?php foreach ($accounts as $a): if (!empty($a['down']) || !in_array($a['platform'], ['tiktok', 'youtube', 'pinterest'], true)) continue; ?>
      <div class="hidden rounded-xl border border-ink-200 p-3" data-po="<?= e($a['id']) ?>" data-pf="<?= e($a['platform']) ?>" role="group" aria-label="<?= e($a['name']) ?>"><div class="flex flex-wrap items-center gap-3">
        <b class="inline-flex items-center gap-1.5"><?= platform_icon($a['platform'], 'w-3.5 h-3.5') ?><?= e($a['name']) ?></b>
        <?php if ($a['platform'] === 'pinterest'): ?><select data-k="board" aria-label="<?= e(t('اللوحة (Board)')) ?>" class="input !mt-0 !py-1.5 !w-auto max-w-full"><option value=""><?= e(t('أول لوحة (تلقائي)')) ?></option></select>
        <?php else: $tk = $a['platform'] === 'tiktok'; ?><select data-k="<?= $tk ? 'privacy' : 'visibility' ?>" aria-label="<?= e(t('مين يشوف الفيديو؟')) ?>" class="input !mt-0 !py-1.5 !w-auto max-w-full"><?php foreach ($tk ? ['' => t('اختر من يشاهده'), 'PUBLIC_TO_EVERYONE' => t('الكل'), 'MUTUAL_FOLLOW_FRIENDS' => t('الأصحاب بس'), 'FOLLOWER_OF_CREATOR' => t('المتابعين بس'), 'SELF_ONLY' => t('أنا بس')] : ['public' => t('عام للكل'), 'unlisted' => t('باللينك بس'), 'private' => t('خاص')] as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select>
        <?php foreach ($tk ? ['comment' => t('اسمح بالتعليقات'), 'duet' => t('اسمح بالـ Duet'), 'stitch' => t('اسمح بالـ Stitch')] : ['kids' => t('الفيديو معمول للأطفال')] as $k => $l): ?><label class="flex items-center gap-2"><input type="checkbox" data-k="<?= $k ?>"<?= $tk ? ' checked' : '' ?>><?= e($l) ?></label><?php endforeach; ?>
        <?php if ($tk): ?><label class="flex items-start gap-2 text-xs w-full"><input type="checkbox" class="mt-0.5" data-k="consent"><span><?= e(t('أقرّ بأنني راجعت الفيديو وأنه يوافق سياسات تيك توك، ومنها سياسة استخدام الموسيقى.')) ?></span></label><?php endif; endif; ?>
      </div></div>
      <?php endforeach; ?>
      <div id="cb-sch" class="hidden rounded-xl border border-ink-200 p-3 space-y-2">
        <div class="flex flex-wrap gap-4"><label class="flex items-center gap-1.5"><input type="radio" name="cbm" value="one" checked><?= e($T['mOne']) ?></label><label class="flex items-center gap-1.5"><input type="radio" name="cbm" value="spread"><?= e($T['mSpread']) ?></label><label class="flex items-center gap-1.5"><input type="radio" name="cbm" value="fill"><?= e($T['mFill']) ?></label></div>
        <p class="cb-fillh hidden text-xs text-ink-500"><?= e($T['mFillH']) ?></p>
        <div class="flex flex-wrap items-end gap-2">
          <label class="block"><span class="label"><?= e($T['start']) ?> <small class="text-ink-500 font-normal">· <?= e(pub_tz_label(site_timezone())) ?></small></span><input id="cb-start" data-dp-now type="datetime-local" class="input !mt-0"></label>
          <span class="cb-spread hidden contents"><label class="block"><span class="label"><?= e($T['every']) ?></span><span class="flex gap-1"><input id="cb-every" type="number" min="1" value="1" class="input !mt-0 !w-20"><select id="cb-unit" aria-label="<?= e(t('وحدة الفاصل')) ?>" class="input !mt-0 !w-auto"><option value="24"><?= e($T['days']) ?></option><option value="1"><?= e($T['hours']) ?></option></select></span></label>
          <label class="block"><span class="label"><?= e($T['window']) ?></span><span class="flex items-center gap-1"><input id="cb-from" aria-label="<?= e(t('من الساعة')) ?>" type="number" min="0" max="23" value="9" class="input !mt-0 !w-16"><?= e($T['and']) ?><input id="cb-to" aria-label="<?= e(t('إلى الساعة')) ?>" type="number" min="1" max="24" value="21" class="input !mt-0 !w-16"></span></label></span>
          <button type="button" id="cb-go" class="btn-primary"></button>
        </div>
        <div id="cb-prev" role="status" class="text-xs text-ink-600"></div>
      </div>
    </div>
    <style>.cb-fl:focus-within{outline:2px solid rgb(var(--brand-500));outline-offset:2px;border-radius:10px}</style>
    <div id="cb-list" class="grid md:grid-cols-2 gap-3 cb-grid"></div>
    <?php endif; ?>
    <div class="mt-6"><?= $hfH ?></div>
    <script<?= csp_nz() ?>>window.CB = <?= json_encode(['url' => url('content_bank'), 'qurl' => $z && can('posts.create') ? url('compose', ['ajax' => 'queue', 'list' => 1]) : '', 'maxUp' => min(8 * 1048576, media_max_bytes()), 'chunk' => min(2 * 1048576, media_max_bytes()), 'sync' => $z && ($cbN['scheduled'] + $cbN['queued'] + $cbN['publishing'] || $cbPrev) ? 1 : 0, 'csrf' => csrf_token(), 'designer' => can('posts.create') && module_enabled('designer') ? url('designer', ['new' => 1]) : '', 'items' => $items, 'plans' => $plans, 't' => $T, 'tz' => site_timezone(), 'conn' => array_filter($accounts, function ($a) { return empty($a['down']); }) ? 1 : 0, 'black' => json_decode((string)setting('ps_blackout_' . $wid, '[]'), true) ?: [], 'rtl' => is_rtl() ? 1 : 0, 'total' => $bk['total'], 'n' => $bk['n'], 'nom' => $bk['nom'], 'bad' => $bk['bad'], 'canEdit' => cb_locked() ? 0 : 1, 'canBack' => can('posts.manage') ? 1 : 0, 'canPub' => (setting('post_approval_' . $wid, '0') !== '1' || can('posts.manage')) ? 1 : 0, 'noConn' => t('اربط حسابات النشر من صفحة التكاملات أولًا.'), 'cmp' => can('posts.create') ? url('compose', ['bank_item' => '__ID__']) : '', 'plan' => can('content.plan') ? url('content_plan', ['plan' => '__ID__']) : '', 'posts' => url('posts'), 'postsT' => t('عرض ما جُدول ونُشر في صفحة المنشورات')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;</script>
    <script src="assets/content-bank.js?v=<?= asset_v('assets/content-bank.js') ?>"></script>
    <script<?= csp_nz() ?>>(function () { // قائمة المراجعة، وفحص حالة ما غادر المخزون بعد ظهور الصفحة
      function post(d) { var b = new FormData(); b.append('_csrf', CB.csrf); Object.keys(d).forEach(function (k) { b.append(k, d[k]); }); return fetch(CB.url, { method: 'POST', body: b, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
      var rv = document.getElementById('cb-rv'), sy = document.getElementById('cb-synced');
      if (rv) rv.addEventListener('click', function (e) { var b = e.target.closest('[data-rvok]'); if (!b) return; var li = b.closest('[data-rv]'), bad = function (m) { b.disabled = false; if (window.fxToast) fxToast(m || CB.t.offline, 'error'); }; b.disabled = true;
        post({ action: 'clrerr', id: li.dataset.rv }).then(function (j) { if (!j.ok) return bad(j.error); li.remove(); var n = rv.querySelectorAll('[data-rv]').length; document.getElementById('cb-rvn').textContent = n; if (!n) rv.remove(); }).catch(function () { bad(); }); });
      sy.querySelector('button').onclick = function () { location.reload(); };
      function sync() { return post({ action: 'sync' }).then(function (j) { if (j && j.ok && j.n) sy.hidden = false; return !!(j && j.n); }).catch(function () { return false; }); }
      if (CB.sync) sync();
      var left = 0, tm = null; window.cbWatch = function () { left = 8; if (!tm) (function next() { tm = setTimeout(function () { sync().then(function (got) { tm = null; if (!got && --left > 0) next(); }); }, 35000); })(); }; })(); // بعد «انشر الآن»: نتابع حتى تؤكد المنصات</script>
    <?php
});
