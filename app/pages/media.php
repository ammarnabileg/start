<?php
/** مكتبة الوسائط: صور وفيديو وملفات الشركة - بتتستخدم من أي صفحة عن طريق window.mediaPick() */
$wid = (int)ws('id');

$mdBoss = can('media.manage') || is_ws_owner(); // المدير: الحذف النهائي، ومشاركة المكتبة كلها، والروابط الدائمة

// ---- عرض ملف للمستخدم المسجل
if (isset($_GET['file'])) {
    $r = media_get($wid, (int)$_GET['file']); if ($r && isset($_GET['ver'])) { $r = can('media.view') || media_mine($r) ? mdx_version_row($wid, (int)$r['id'], (int)$_GET['ver']) : null; if (!$r || !is_file(media_file_path($wid, $r))) { http_response_code(404); exit; } media_send(media_file_path($wid, $r), $r, false, isset($_GET['dl']), 86400); exit; } $th = isset($_GET['thumb']);
    if ($r && !empty($r['deleted_at']) && !can('media.view') && !media_mine($r)) $r = null; // السلة لمن يرى المكتبة أو لمن رفع الملف
    $p = $r ? ($th ? media_thumb_path($wid, $r) : media_file_path($wid, $r)) : '';
    if (!$r || !is_file($p)) { http_response_code(404); exit; }
    media_send($p, $r, $th, isset($_GET['dl']), $th ? 2592000 : 86400);
}

// ---- تحميل أكتر من ملف (ومجلدات) كـ ZIP. الفحص أولًا (check) فيظهر الخطأ داخل المكتبة، ثم التحميل
$mdZip = function (string $idsIn, array $dirs) use ($wid): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $idsIn))))); $rows = []; $max = 2000;
    foreach (media_rows($wid, array_slice($ids, 0, $max + 1)) as $id => $r) if (empty($r['deleted_at'])) $rows[$id] = $r;
    foreach (array_slice($dirs, 0, 100) as $d) { $d = (string)$d; if ($d === '') continue;
        $st = db()->prepare('SELECT * FROM media_files WHERE workspace_id = ? AND deleted_at IS NULL AND (folder = ? OR folder LIKE ?) ORDER BY id LIMIT ' . ($max + 1)); $st->execute([$wid, $d, addcslashes($d, '%_\\') . '/%']);
        foreach ($st->fetchAll() as $r) $rows[(int)$r['id']] = $r; }
    if (count($rows) > $max || count($ids) > $max) return ['files' => [], 'missing' => [], 'size' => 0, 'error' => t('الحد الأقصى %s ملف في التحميل الواحد. حدّد عددًا أقل.', $max)];
    return media_zip_plan($wid, array_values($rows), 1024 * 1048576);
};
if (isset($_GET['zip']) || isset($_POST['zip'])) {
    $plan = $mdZip((string)($_POST['zip'] ?? $_GET['zip']), (array)json_decode((string)($_POST['dirs'] ?? '[]'), true));
    if (!empty($_POST['check'])) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => $plan['error'] === '', 'error' => $plan['error'], 'n' => count($plan['files'])], JSON_UNESCAPED_UNICODE); exit; }
    if ($plan['error'] !== '') media_msg_page(422, $plan['error']);
    media_zip_send($plan, 'media-' . date('Y-m-d'));
}

// ---- JSON
$json = function ($a) { header('Content-Type: application/json; charset=utf-8'); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
mdx_db();
if (in_array($_GET['ajax'] ?? '', ['more', 'report'], true)) { if ($_GET['ajax'] === 'report') $json(['ok' => true] + mdx_report($wid)); $r = media_get($wid, (int)($_GET['id'] ?? 0)); $json($r ? ['ok' => true, 'vers' => can('media.view') || media_mine($r) ? mdx_versions($wid, (int)$r['id']) : [], 'hist' => mdx_history($wid, $r)] : ['ok' => false, 'error' => t('الملف مش موجود')]); }
if (($_GET['ajax'] ?? '') === 'uses') { $r = media_get($wid, (int)($_GET['id'] ?? 0)); $json($r ? ['ok' => true, 'uses' => media_uses($wid, (int)$r['id'])] : ['ok' => false, 'error' => t('الملف مش موجود')]); }
if (($_GET['ajax'] ?? '') === 'shares') $json(!can('posts.create') ? ['ok' => true, 'shares' => []] : ['ok' => true, 'shares' => media_shares($wid, (string)($_GET['folder'] ?? ''))]);
if (in_array($_GET['ajax'] ?? '', ['list', 'ids'], true)) { // صفحات (للسرعة)
    $off = max(0, (int)($_GET['offset'] ?? 0)); $aft = max(0, (int)($_GET['after'] ?? 0)); $first = !$off && !$aft && $_GET['ajax'] === 'list'; $lim = max(1, min(500, (int)($_GET['limit'] ?? 200)));
    if ($first && (int)($_SESSION['md_maint_' . $wid] ?? 0) < time() - 600) { $_SESSION['md_maint_' . $wid] = time(); try { media_sync_ai($wid); } catch (Throwable $e) { error_log('media sync: ' . $e->getMessage()); } try { media_purge_old($wid); } catch (Throwable $e) { error_log('media purge: ' . $e->getMessage()); } }
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // القراءة لا تحجز بقية طلبات المستخدم
    $loc = in_array($_GET['loc'] ?? '', ['all', 'every', 'folder', 'recent', 'star', 'dup', 'image', 'video', 'audio', 'doc', 'trash'], true) ? $_GET['loc'] : 'all'; $by = max(0, (int)($_GET['by'] ?? 0));
    $aq = [mb_substr((string)($_GET['f'] ?? ''), 0, 120), mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100), (string)($_GET['sort'] ?? 'date'), (int)($_GET['dir'] ?? -1)]; $xf = mdx_filter(in_str($_GET, 'x', 600));
    try {
        if ($_GET['ajax'] === 'ids') $json(['ok' => true] + media_query_ids($wid, $loc, $aq[0], $aq[1], $aq[2], $aq[3], $by, 5000, $xf));
        [$items, $total] = media_query($wid, $loc, $aq[0], $aq[1], $aq[2], $aq[3], $off, $lim, $aft, $by, $xf);
        $json(['ok' => true, 'items' => $items, 'total' => $total, 'more' => count($items) >= $lim] + ($first && ($_GET['meta'] ?? '1') !== '0' ? ['folders' => (object)media_folders($wid), 'locks' => array_map('strval', array_keys(media_locks($wid)['d'])), 'counts' => ($mc = media_counts($wid)), 'usage' => $mc['size'], 'usageTrash' => $mc['sizeTrash'], 'usageBy' => $mc['by'], 'people' => (object)media_people($wid), 'max' => media_max_bytes()] + mdx_list_meta($wid)
            + ($mdBoss ? ['free' => (int)(@disk_free_space(UPLOADS_DIR) ?: -1)] : []) : [])); // مساحة الخادم للمدير فقط
    } catch (Throwable $e) { $json(['ok' => false, 'error' => media_err($e)]); }
}
if (isset($_GET['ajax'])) { http_response_code(400); $json(['ok' => false, 'error' => t('طلب غير معروف.')]); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['action'] ?? '');
    $ffull = function ($v) { $parts = array_filter(array_map(function ($x) { return trim((string)preg_replace('/[\x00-\x1f\\\\]+/u', '', $x)); }, explode('/', (string)$v)), function ($x) { return $x !== '' && $x !== '.' && $x !== '..'; }); return implode('/', $parts); };
    $fclean = function ($v) use ($ffull) { return rtrim(mb_substr($ffull($v), 0, 120), '/ '); };
    $longMsg = t('مسار المجلد طويل. الحد الأقصى 120 حرفًا مع المجلدات التي فوقه.');
    $twin = function (string $f) { return t('يوجد مجلد باسم «%s»، والاسمان يختلفان في حالة الأحرف فقط. اختر اسمًا آخر.', $f); };
    $like = function ($f) { return addcslashes($f, '%_\\') . '/%'; };
    if (!can('posts.create')) $json(['ok' => false, 'error' => t('مش مسموحلك تعدّل المكتبة.')]);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // رفع ملف كبير أو معالجته لا يجمّد بقية صفحات العضو
    $mdGone = t('الملف لم يعد موجودًا. حدّث الصفحة.');
    try {
    // صور وفيديوهات مجانية توفّرها المنصة
    if ($act === 'stock' || $act === 'stock_add') {
        $k = ($_POST['kind'] ?? '') === 'video' ? 'video' : 'image';
        if ($act === 'stock_add') { $row = stock_add($wid, $k, (string)($_POST['id'] ?? '')); $json(['ok' => true, 'item' => $row]); }
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        [$it, $more] = stock_search($k, mb_substr(trim((string)($_POST['q'] ?? '')), 0, 80), max(1, min(50, (int)($_POST['page'] ?? 1)))); $json(['ok' => true, 'items' => $it, 'more' => $more]);
    }
    if ($act === 'upload') {
        $items = []; $errs = []; $files = $_FILES['files'] ?? null; $dst = media_folder_canon($wid, $fclean($_POST['folder'] ?? '')); if (mb_strlen($ffull($_POST['folder'] ?? '')) > 120) $json(['ok' => false, 'items' => [], 'errors' => [$longMsg], 'error' => $longMsg]);
        if (!$files || !is_array($files['name']) || !array_filter($files['name'], 'strlen')) $json(['ok' => false, 'items' => [], 'errors' => [t('لم يصل أي ملف إلى الخادم. قد يكون الملف أكبر من المسموح.')], 'error' => t('لم يصل أي ملف إلى الخادم. قد يكون الملف أكبر من المسموح.')]);
        foreach ($files['name'] as $i => $n) {
            try { $items[] = media_store_upload($wid, ['name' => $n, 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]], $dst); }
            catch (Throwable $e) { $errs[] = $n . ': ' . media_err($e); }
        }
        if (count($items) === 1 && $items[0]['kind'] === 'video' && !$items[0]['vt'] && media_video_thumb($wid, $items[0]['id'], $_FILES['vthumb'] ?? null, (int)($_POST['vw'] ?? 0), (int)($_POST['vh'] ?? 0))) $items[0] = media_row(media_get($wid, $items[0]['id'])) + $items[0];
        if ($items) { media_folders_keep($wid, [$dst]); log_activity('media.upload', (string)count($items)); }
        $json(['ok' => (bool)$items, 'warn' => $items ? media_shared_text($wid, $dst) : '', 'items' => $items, 'errors' => $errs] + (!$items && $errs ? ['error' => $errs[0]] : []));
    }
    $id = (int)($_POST['id'] ?? 0); $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? ($id ? [$id] : [])))))); // الواجهة ترسلها دفعات من 200
    if ($act === 'derive') { // نسخة معدلة (قص/تصغير) من المتصفح: صورة جديدة جنب الأصل
        $src = media_get($wid, (int)($_POST['src'] ?? 0)); $f = $_FILES['file'] ?? null;
        if (!$src || !$f || !empty($src['deleted_at'])) $json(['ok' => false, 'error' => t('الملف مش موجود')]);
        $f['name'] = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 200) ?: $src['name']; $dest = isset($_POST['folder']) ? $fclean($_POST['folder']) : (string)$src['folder'];
        $row = media_store_upload($wid, $f, $dest); media_folders_keep($wid, [$dest]); log_activity('media.upload', '1'); $json(['ok' => true, 'item' => $row]);
    }
    if ($act === 'clash') $json(['ok' => true, 'hit' => (object)mdx_clash($wid, (array)json_decode(in_str($_POST, 'list', 400000), true))]);
    if ($act === 'replace') { $row = mdx_replace($wid, $id, is_array($_FILES['file'] ?? null) && is_string($_FILES['file']['name'] ?? null) ? $_FILES['file'] : []); $mdBack = media_recheck_text($row['back_posts'] ?? []); if ($row['kind'] === 'video' && empty($row['same']) && media_video_thumb($wid, $id, $_FILES['vthumb'] ?? null, (int)($_POST['vw'] ?? 0), (int)($_POST['vh'] ?? 0))) $row = media_row(media_get($wid, $id)); log_activity('media.replace', $row['name']); $json(['ok' => true, 'item' => $row, 'items' => [$row], 'warn' => $mdBack]); }
    if ($act === 'ver_back') { $row = mdx_version_back($wid, $id, (int)($_POST['ver'] ?? 0)); log_activity('media.replace', $row['name']); $json(['ok' => true, 'item' => $row, 'warn' => media_recheck_text($row['back_posts'] ?? [])]); }
    if ($act === 'optimize') { @set_time_limit(120); $dry = !empty($_POST['dry']); $o = []; foreach (array_slice($ids, 0, 3) as $x) { try { $o[] = mdx_optimize($wid, $x, in_str($_POST, 'fmt', 5), (int)($_POST['max'] ?? 0), $dry); } catch (Throwable $e) { $o[] = ['id' => $x, 'was' => 0, 'now' => 0, 'skip' => true, 'why' => media_err($e)]; } } if (!$dry && ($dn = count(array_filter($o, function ($x) { return empty($x['skip']); })))) log_activity('media.optimize', (string)$dn); $json(['ok' => true, 'items' => $o, 'warn' => media_recheck_text(array_merge([], ...array_map(function ($x) { return $x['back_posts'] ?? []; }, $o)))]); }
    if ($act === 'meta') { $fd = in_str($_POST, 'field', 10); $n = mdx_meta($wid, $ids, $fd, in_str($_POST, 'value', 4100), $mdBoss); if ($n && in_array($fd, ['state', 'rights', 'note'], true)) log_activity('media.meta', note_list([note(['state' => 'الحالة', 'rights' => 'مدة الحقوق', 'note' => 'الملاحظة'][$fd]), ': ' . $n], '')); $json($n ? ['ok' => true, 'n' => $n] : ['ok' => false, 'error' => $mdGone]); }
    if ($act === 'rename_many') { $was = mdx_rename_many($wid, (array)json_decode(in_str($_POST, 'names', 400000), true)); if ($was) log_activity('media.rename', (string)count($was)); $json(['ok' => true, 'n' => count($was), 'was' => (object)$was]); }
    if ($act === 'dir_set') { mdx_dir_set($wid, (array)json_decode(in_str($_POST, 'dirs', 20000), true), in_str($_POST, 'field', 10), (int)($_POST['value'] ?? 0)); $json(['ok' => true]); }
    if ($act === 'smart_add') { mdx_smart_add($wid, in_str($_POST, 'name', 200), in_str($_POST, 'q', 200), mdx_filter(in_str($_POST, 'x', 600))); $json(['ok' => true]); }
    if ($act === 'smart_del') { mdx_smart_del($wid, in_str($_POST, 'sid', 20), $mdBoss); $json(['ok' => true]); }
    if ($act === 'rename') { $n = mb_substr(trim((string)preg_replace('/[\x00-\x1f\/\\\\]+/u', '', (string)($_POST['name'] ?? ''))), 0, 255); if ($n === '') $json(['ok' => false, 'error' => t('اكتب اسمًا للملف.')]);
        $cur = media_get($wid, $id); if (!$cur || !empty($cur['deleted_at'])) $json(['ok' => false, 'error' => $mdGone]); media_guard_files($wid, [$id]);
        $oe = pathinfo((string)$cur['name'], PATHINFO_EXTENSION); if ($oe !== '' && strcasecmp(pathinfo($n, PATHINFO_EXTENSION), $oe) !== 0) $n = mb_substr($n, 0, 250 - mb_strlen($oe)) . '.' . $oe; // الامتداد يبقى كما هو
        $dq = db()->prepare('SELECT 1 FROM media_files WHERE workspace_id = ? AND folder = ? AND name = ? AND id <> ? AND deleted_at IS NULL LIMIT 1'); $dq->execute([$wid, (string)$cur['folder'], $n, $id]); if ($dq->fetchColumn()) $json(['ok' => false, 'error' => t('يوجد ملف بهذا الاسم في المجلد نفسه.')]);
        db()->prepare('UPDATE media_files SET name = ? WHERE workspace_id = ? AND id = ? AND deleted_at IS NULL')->execute([$n, $wid, $id]); if ($n !== $cur['name']) { mdx_log($wid, [$id], 'rename', $cur['name'] . ' ← ' . $n); log_activity('media.rename', note_raw($cur['name'] . ' ← ' . $n)); } $json(['ok' => true, 'name' => $n]); }
    if ($act === 'tags') { $cur = media_get($wid, $id); if (!$cur || !empty($cur['deleted_at'])) $json(['ok' => false, 'error' => $mdGone]); if (!$mdBoss) media_guard_files($wid, [$id]); $tg = media_tags_clean(in_str($_POST, 'tags', 5000)); if (mb_strlen($tg) > 500) $json(['ok' => false, 'error' => t('الوسوم أطول من 500 حرف (%s). احذف بعضها ثم احفظ.', mb_strlen($tg)), 'long' => true]);
        db()->prepare('UPDATE media_files SET tags = ? WHERE workspace_id = ? AND id = ? AND deleted_at IS NULL')->execute([$tg, $wid, $id]); if ($tg !== (string)$cur['tags']) { mdx_log($wid, [$id], 'tags', $tg); log_activity('media.tags', note_raw((string)$cur['name'])); } $json(['ok' => true, 'tags' => $tg]); }
    if ($act === 'move') { if (mb_strlen($ffull($_POST['folder'] ?? '')) > 120) $json(['ok' => false, 'error' => $longMsg]);
        $f = $fclean($_POST['folder'] ?? ''); $was = []; media_guard_files($wid, $ids); $n = media_move($wid, $ids, $f, $was); if (!$n) $json(['ok' => false, 'error' => $mdGone]); mdx_log($wid, $ids, 'move', $f); log_activity('media.move', note_list([$n . ' ← ', $f !== '' ? note_raw($f) : note('من غير فولدر')], '')); $json(['ok' => true, 'n' => $n, 'was' => (object)$was, 'warn' => media_shared_text($wid, $f)]); }
    if ($act === 'used') { $ds = array_slice(array_values(array_filter((array)json_decode(in_str($_POST, 'dirs', 20000), true), function ($d) { return is_string($d) && $d !== ''; })), 0, 100); $lk = 0; // وكم رابط مشاركة سيُغلق مع المجلدات
        if ($ds) { $q = db()->prepare('SELECT COUNT(*) FROM media_shares WHERE workspace_id = ? AND BINARY folder IN (' . media_in($ds) . ') AND (expires_at IS NULL OR expires_at > ?)'); $q->execute(array_merge([$wid], $ds, [date('Y-m-d H:i:s')])); $lk = (int)$q->fetchColumn(); }
        $json(['ok' => true, 'links' => $lk] + array_diff_key(media_uses_sum($wid, explode(',', in_str($_POST, 'list', 60000)), $ds), ['by' => 1])); }
    if ($act === 'delete') { media_guard_files($wid, $ids); $n = media_trash($wid, $ids); if (!$n) $json(['ok' => false, 'error' => $mdGone]); mdx_log($wid, $ids, 'trash'); log_activity('media.trash', (string)$n); $json(['ok' => true, 'n' => $n, 'warn' => media_recheck_text(media_recheck($wid, $ids))]); }
    if ($act === 'restore') { $n = media_restore($wid, $ids); if (!$n) $json(['ok' => false, 'error' => $mdGone]); mdx_log($wid, $ids, 'restore'); log_activity('media.restore', (string)$n); $json(['ok' => true, 'n' => $n]); }
    if (in_array($act, ['purge', 'empty_trash'], true) && !$mdBoss) $json(['ok' => false, 'error' => t('الحذف النهائي متاح للمدير فقط.')]);
    if ($act === 'purge') { $n = media_purge($wid, $ids); if (!$n) $json(['ok' => false, 'error' => $mdGone]); log_activity('media.purge', (string)$n); $json(['ok' => true, 'n' => $n]); }
    if ($act === 'empty_trash') { // دفعات من 300، والواجهة تكرر الطلب حتى لا يبقى شيء
        $st = db()->prepare('SELECT id FROM media_files WHERE workspace_id = ? AND deleted_at IS NOT NULL ORDER BY id LIMIT 300'); $st->execute([$wid]); $n = media_purge($wid, $st->fetchAll(PDO::FETCH_COLUMN));
        $st = db()->prepare('SELECT COUNT(*) FROM media_files WHERE workspace_id = ? AND deleted_at IS NOT NULL'); $st->execute([$wid]); $left = (int)$st->fetchColumn();
        if ($n) log_activity('media.purge', note('تفريغ السلة: %s', $n)); $json(['ok' => $n > 0 || !$left, 'n' => $n, 'left' => $left]); }
    if (in_array($act, ['copy', 'lock', 'props'], true)) {
        $ds = array_slice(array_values(array_filter((array)json_decode(in_str($_POST, 'dirs', 20000), true), function ($d) { return is_string($d) && $d !== ''; })), 0, 100);
        if ($act === 'props') $json(['ok' => true] + media_props($wid, $ids, $ds));
        if ($act === 'copy') { if (mb_strlen($ffull($_POST['folder'] ?? '')) > 120) $json(['ok' => false, 'error' => $longMsg]);
            $r = media_copy($wid, $ids, $ds, media_folder_canon($wid, $fclean($_POST['folder'] ?? ''))); mdx_log($wid, $r['ids'], 'copy'); log_activity('media.copy', (string)(count($r['ids']) + count($r['dirs']))); $json(['ok' => true] + $r); }
        if (!$mdBoss) $json(['ok' => false, 'error' => t('القفل وفتحه متاحان للمدير فقط.')]);
        $n = media_lock_set($wid, $ids, $ds, !empty($_POST['on']), in_str($_POST, 'why', 400)); if ($n) mdx_log($wid, $ids, !empty($_POST['on']) ? 'lock' : 'unlock', !empty($_POST['on']) ? in_str($_POST, 'why', 200) : ''); if (!$n) $json(['ok' => false, 'error' => $mdGone]); log_activity(!empty($_POST['on']) ? 'media.lock' : 'media.unlock', (string)$n); $json(['ok' => true, 'n' => $n]);
    }
    if ($act === 'star') { $on = !empty($_POST['on']) ? 1 : 0; $n = 0; foreach (media_chunks($ids) as $c) { $w = 'workspace_id = ? AND id IN (' . media_in($c) . ') AND deleted_at IS NULL'; $a = array_merge([$wid], $c); $st = db()->prepare("SELECT COUNT(*) FROM media_files WHERE $w"); $st->execute($a); $n += (int)$st->fetchColumn(); db()->prepare("UPDATE media_files SET starred = ? WHERE $w")->execute(array_merge([$on], $a)); } $json($n ? ['ok' => true, 'n' => $n] : ['ok' => false, 'error' => $mdGone]); }
    if ($act === 'folder_rename') { // تغيير الاسم أو نقل المجلد كله (from ← to): كل ما بداخله وروابط مشاركته معًا أو لا شيء
        $old = $fclean($_POST['from'] ?? ''); $new = $ffull($_POST['to'] ?? ''); if ($old === '' || $new === '') $json(['ok' => false, 'error' => t('اكتب اسمًا صالحًا للمجلد.')]);
        if ($new === $old) $json(['ok' => true, 'folder' => $new]);
        if (!media_folder_exists($wid, $old)) $json(['ok' => false, 'error' => t('هذا المجلد غير موجود.')]);
        media_guard_dir($wid, $old); if (media_dir_sys($new)) $json(['ok' => false, 'error' => t('هذا الاسم محجوز لمجلد تستخدمه المنصة. اختر اسمًا آخر.')]);
        if (strpos($new, $old . '/') === 0) $json(['ok' => false, 'error' => t('لا يمكن نقل المجلد إلى داخل نفسه.')]);
        if (media_folder_exists($wid, $new)) $json(['ok' => false, 'error' => t('يوجد مجلد بهذا الاسم بالفعل.')]);
        if (($tw = media_folder_twin($wid, $new, $old)) !== '') $json(['ok' => false, 'error' => $twin($tw)]);
        $deep = mb_strlen($old); $q = db()->prepare('SELECT MAX(CHAR_LENGTH(folder)) FROM media_files WHERE workspace_id = ? AND BINARY folder LIKE ?'); $q->execute([$wid, $like($old)]); $deep = max($deep, (int)$q->fetchColumn());
        foreach (array_keys(media_folders($wid)) as $x) if (strpos((string)$x, $old . '/') === 0) $deep = max($deep, mb_strlen((string)$x));
        if ($deep - mb_strlen($old) + mb_strlen($new) > 120) $json(['ok' => false, 'error' => $longMsg]);
        $pdo = db(); $pdo->beginTransaction();
        try {
            foreach (['media_shares', 'media_files'] as $tb) $pdo->prepare("UPDATE $tb SET folder = CONCAT(?, SUBSTRING(folder, ?)) WHERE workspace_id = ? AND (BINARY folder = ? OR BINARY folder LIKE ?)")->execute([$new, mb_strlen($old) + 1, $wid, $old, $like($old)]); // روابط المشاركة تمشي مع المجلد
            media_folders_edit($wid, function (array $k) use ($old, $new) { $k = array_map(function ($f) use ($old, $new) { return $f === $old || strpos($f, $old . '/') === 0 ? $new . substr($f, strlen($old)) : $f; }, $k); $k[] = $new; return $k; });
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        mdx_dir_moved($wid, $old, $new); log_activity('media.folder_rename', $old . ' ← ' . $new); $json(['ok' => true, 'folder' => $new]);
    }
    if ($act === 'folder_delete') { // الملفات اللي جواه بتطلع للفولدر الأب، مش بتتمسح
        $old = $fclean($_POST['folder'] ?? ''); if ($old === '') $json(['ok' => false, 'error' => t('اكتب اسمًا صالحًا للمجلد.')]);
        if (!media_folder_exists($wid, $old)) $json(['ok' => false, 'error' => t('هذا المجلد غير موجود.')]);
        media_guard_dir($wid, $old); if (!$mdBoss && media_shares_others($wid, $old)) $json(['ok' => false, 'error' => t('لهذا المجلد رابط مشاركة أنشأه زميل لك، وحذفه يوقف الرابط. اطلب ذلك من مدير المكتبة.')]);
        [$parent, $lk, $tok] = media_folder_drop($wid, $old);
        log_activity('media.folder_delete', $old); $json(['ok' => true, 'folder' => $parent, 'links' => $lk, 'undo' => $tok]);
    }
    if ($act === 'folder_undo') { $f = media_folder_undo($wid, in_str($_POST, 'tok', 40)); log_activity('media.folder_undo', $f); $json(['ok' => true, 'folder' => $f]); }
    if ($act === 'folder') {
        if (mb_strlen($ffull($_POST['name'] ?? '')) > 120) $json(['ok' => false, 'error' => $longMsg]);
        $f = $fclean($_POST['name'] ?? ''); if ($f === '') $json(['ok' => false, 'error' => t('اكتب اسمًا صالحًا للمجلد.')]);
        if (media_folder_exists($wid, $f)) $json(['ok' => false, 'error' => t('يوجد مجلد بهذا الاسم بالفعل.'), 'folder' => $f]);
        $f = media_folder_canon($wid, strpos($f, '/') !== false ? substr($f, 0, strrpos($f, '/')) : '') . (strpos($f, '/') !== false ? strrchr($f, '/') : $f); if (($tw = media_folder_twin($wid, $f)) !== '') $json(['ok' => false, 'error' => $twin($tw), 'folder' => $tw]);
        media_folders_keep($wid, [$f]); log_activity('media.folder_new', $f); $json(['ok' => true, 'folder' => $f]);
    }
    if ($act === 'ai_tag') {
        if (!can('ai.use') || !function_exists('ai_connection') || !ai_connection()) $json(['ok' => false, 'error' => t('اربط مزود ذكاء اصطناعي الأول من صفحة التكاملات.')]);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // القراءة قد تطول: لا نجمّد بقية الصفحات
        $out = []; $errs = [];
        foreach (array_slice($ids, 0, 5) as $x) { try { $out[] = media_ai_tag($wid, $x, !empty($_POST['rename'])); } catch (Throwable $e) { $errs[] = media_err($e); } }
        if ($out) log_activity('media.ai_tag', (string)count($out));
        $json(['ok' => (bool)$out, 'items' => $out, 'errors' => $errs] + (!$out ? ['error' => $errs[0] ?? $mdGone] : []));
    }
    if ($act === 'share_create') {
        $f = $fclean($_POST['folder'] ?? ''); $days = !empty($_POST['forever']) ? 0 : (int)in_str($_POST, 'days', 10);
        if (empty($_POST['forever']) && (!ctype_digit(in_str($_POST, 'days', 10)) || $days < 1 || $days > 365)) $json(['ok' => false, 'error' => t('مدة الرابط بين يوم واحد و365 يومًا.')]);
        if (!$mdBoss && $f === '') $json(['ok' => false, 'error' => t('مشاركة المكتبة كلها متاحة للمدير فقط. شارك مجلدًا محددًا.')]);
        if (!$mdBoss && $days === 0) $json(['ok' => false, 'error' => t('الرابط الدائم متاح للمدير فقط. اختر مدة محددة.')]);
        if (!$mdBoss && $days > 30) $json(['ok' => false, 'error' => t('أقصى مدة للرابط 30 يومًا. المدة الأطول متاحة للمدير فقط.')]);
        if (!media_folder_exists($wid, $f)) $json(['ok' => false, 'error' => t('هذا المجلد غير موجود.')]);
        $sh = media_share_create($wid, $f, $days, !empty($_POST['dl'])); log_activity('media.share', note_list([$f !== '' ? note_raw($f) : note('المكتبة كلها'), ' · ', $days ? note('المدة بالأيام: %s', $days) : note('دائم'), ' · ', !empty($_POST['dl']) ? note('مع التحميل') : note('عرض فقط')], '')); $json(['ok' => true] + $sh);
    }
    if ($act === 'share_revoke') { $q = db()->prepare('SELECT * FROM media_shares WHERE workspace_id = ? AND id = ?'); $q->execute([$wid, (int)($_POST['sid'] ?? 0)]); $sr = $q->fetch() ?: [];
        if ($sr && !$mdBoss && (int)$sr['created_by'] !== (int)(current_user()['id'] ?? 0)) $json(['ok' => false, 'error' => t('هذا الرابط أنشأه زميل لك. يلغيه هو أو مدير المكتبة.')]); $q = db()->prepare('DELETE FROM media_shares WHERE workspace_id = ? AND id = ?'); $q->execute([$wid, (int)($_POST['sid'] ?? 0)]); if (!$q->rowCount()) $json(['ok' => false, 'error' => t('أُلغي هذا الرابط من قبل.')]); log_activity('media.share_revoke', $sr['folder'] === MEDIA_SHARE_FILES ? note('ملفات محددة') : ($sr['folder'] !== '' ? note_raw((string)$sr['folder']) : note('المكتبة كلها'))); $json(['ok' => true]); }
    if ($act === 'public') {
        $err = null; $z = zernio_or_null($err); if (!$z) $json(['ok' => false, 'error' => t('خدمة النشر غير مربوطة. اربط حسابات التواصل أولًا لإنشاء رابط عام.')]);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $out = []; $bad = []; $why = ''; $ctx = preg_replace('/[^a-z_]/', '', (string)($_POST['ctx'] ?? 'link')) ?: 'link'; $ref = mb_substr((string)($_POST['ref'] ?? ''), 0, 200);
        foreach ($ids as $x) { try { $out[$x] = media_public_url($z, $wid, $x, $ctx, $ref); } catch (Throwable $e) { $r = media_get($wid, $x); $bad[] = $r ? (string)$r['name'] : '#' . $x; $why = media_err($e); } } // ملف متعثر لا يوقف الباقي
        if ($bad || !$out) $json(['ok' => false, 'urls' => (object)$out, 'error' => $bad ? t('تعذّر تجهيز رابط عام لهذه الملفات: %s', implode('، ', array_slice($bad, 0, 5)) . (count($bad) > 5 ? '…' : '')) . '. ' . $why : $mdGone]);
        $json(['ok' => true, 'urls' => $out]);
    }
    } catch (Throwable $e) { $json(['ok' => false, 'error' => media_err($e)]); }
    $json(['ok' => false, 'error' => t('طلب غير معروف.')]);
}

render(t('مكتبة الوسائط'), 'media', function () {
    ?>
    <div id="media-page" data-media-page="1" class="min-h-[60vh]"><div class="card p-8 text-center text-sm text-ink-500"><?= e(t('بيحمّل...')) ?></div></div>
    <script<?= csp_nz() ?>>document.addEventListener('DOMContentLoaded', function () { var box = document.getElementById('media-page'), go = function () { window.mediaLoad(function () { window.Media.page(box); }, function () {
        box.innerHTML = '<div class="card p-8 text-center text-sm text-ink-600"><p role="alert"></p><button type="button" class="btn-ghost text-sm mt-3"></button></div>'; box.querySelector('p').textContent = window.MEDIA.s.loadErr; var b = box.querySelector('button'); b.textContent = window.MEDIA.s.retry; b.onclick = go; }); }; go(); });</script>
    <?php
}, ['full' => true]);
