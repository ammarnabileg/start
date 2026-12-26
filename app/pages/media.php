<?php
/** مكتبة الوسائط: صور وفيديو وملفات الشركة - بتتستخدم من أي صفحة عن طريق window.mediaPick() */
$wid = (int)ws('id');

// ---- عرض ملف للمستخدم المسجل
if (isset($_GET['file'])) {
    $r = media_get($wid, (int)$_GET['file']);
    $p = $r ? (isset($_GET['thumb']) ? media_thumb_path($wid, $r) : media_file_path($wid, $r)) : '';
    if (!$r || !is_file($p)) { http_response_code(404); exit; }
    header('Content-Type: ' . (isset($_GET['thumb']) && strpos($p, '/thumbs/') !== false ? (substr($p, -4) === '.png' ? 'image/png' : (substr($p, -5) === '.webp' ? 'image/webp' : 'image/jpeg')) : $r['mime']));
    $fsz = (int)filesize($p);
    $etag = '"' . $r['id'] . '-' . substr(md5((string)$r['size'] . $r['path'] . (isset($_GET['thumb']) ? 't2' : '')), 0, 12) . '"';
    header('ETag: ' . $etag); header('Cache-Control: private, max-age=' . (isset($_GET['thumb']) ? 2592000 : 86400));
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    header('X-Content-Type-Options: nosniff');
    $inline = in_array(media_kind($r['mime']), ['image', 'video', 'audio'], true) || $r['mime'] === 'application/pdf';
    header('Content-Disposition: ' . ($inline && !isset($_GET['dl']) ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($r['name']));
    if ($r['mime'] !== 'application/pdf' && !$inline) header("Content-Security-Policy: sandbox");
    // طلب جزء من الملف (الفيديو يُحمَّل على أجزاء بدل تنزيله كاملًا)
    header('Accept-Ranges: bytes'); $from = 0; $to = $fsz - 1;
    if (!isset($_GET['thumb']) && $fsz > 0 && preg_match('/^bytes=(\d*)-(\d*)$/', (string)($_SERVER['HTTP_RANGE'] ?? ''), $rm) && ($rm[1] !== '' || $rm[2] !== '')) {
        if ($rm[1] === '') { $from = max(0, $fsz - (int)$rm[2]); } else { $from = (int)$rm[1]; if ($rm[2] !== '') $to = min($to, (int)$rm[2]); }
        if ($from > $to || $from >= $fsz) { http_response_code(416); header('Content-Range: bytes */' . $fsz); exit; }
        http_response_code(206); header('Content-Range: bytes ' . $from . '-' . $to . '/' . $fsz);
    }
    header('Content-Length: ' . ($to - $from + 1));
    if (function_exists('session_write_close')) @session_write_close();
    while (ob_get_level() > 0) @ob_end_clean();
    $fh = fopen($p, 'rb'); if (!$fh) { http_response_code(404); exit; } fseek($fh, $from); $left = $to - $from + 1;
    while ($left > 0 && !feof($fh)) { $buf = fread($fh, (int)min(262144, $left)); if ($buf === false || $buf === '') break; echo $buf; $left -= strlen($buf); flush(); if (connection_aborted()) break; }
    fclose($fh); exit;
}

// ---- تحميل أكتر من ملف كـ ZIP
if (isset($_GET['zip'])) {
    $ids = array_slice(array_filter(array_map('intval', explode(',', (string)$_GET['zip']))), 0, 300);
    if (!$ids || !class_exists('ZipArchive')) { http_response_code(400); exit; }
    $tmp = tempnam(sys_get_temp_dir(), 'mz'); ignore_user_abort(true); register_shutdown_function(function () use ($tmp) { if (is_file($tmp)) @unlink($tmp); }); $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE); $used = []; $zTot = 0; $zMiss = [];
    foreach ($ids as $id) { $r = media_get($wid, $id); if (!$r || !empty($r['deleted_at'])) continue; $p = media_file_path($wid, $r); if (!is_file($p)) { $zMiss[] = (string)$r['name']; continue; }
        $zTot += (int)filesize($p); if ($zTot > 1024 * 1048576) { $z->close(); @unlink($tmp); http_response_code(413); header('Content-Type: text/html; charset=utf-8'); exit('<meta charset="utf-8"><p style="font-family:sans-serif;padding:2rem">' . e(t('الملفات المحددة أكبر من 1 غيغابايت. نزّلها على دفعات أصغر.')) . '</p>'); }
        $n = preg_replace('/[\x00-\x1f\/\\\\]+/u', '_', (string)$r['name']); $base = $n; $k = 2; while (isset($used[mb_strtolower($r['folder'] . '/' . $n)])) { $n = preg_replace('/(\.[^.]+)?$/', ' (' . $k++ . ')$1', $base, 1); } $used[mb_strtolower($r['folder'] . '/' . $n)] = 1;
        $z->addFile($p, ($r['folder'] !== '' ? $r['folder'] . '/' : '') . $n); }
    $cnt = $z->numFiles; if ($cnt && $zMiss) $z->addFromString('_missing.txt', t('ملفات لم تُضف لأنها غير موجودة على الخادم:') . "\n" . implode("\n", $zMiss)); $z->close();
    if (!$cnt) { @unlink($tmp); http_response_code(404); exit(t('لا توجد ملفات صالحة للتحميل.')); }
    header('Content-Type: application/zip'); header('Content-Length: ' . filesize($tmp)); header('Content-Disposition: attachment; filename="media-' . date('Y-m-d') . '.zip"');
    readfile($tmp); @unlink($tmp); exit;
}

// ---- JSON
$json = function ($a) { header('Content-Type: application/json; charset=utf-8'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
if (($_GET['ajax'] ?? '') === 'uses') $json(['ok' => true, 'uses' => media_uses($wid, (int)($_GET['id'] ?? 0))]);
if (($_GET['ajax'] ?? '') === 'shares') $json(!can('posts.create') ? ['ok' => true, 'shares' => []] : ['ok' => true, 'shares' => media_shares($wid, (string)($_GET['folder'] ?? ''))]);
if (($_GET['ajax'] ?? '') === 'list' && isset($_GET['loc'])) { // صفحات (للسرعة)
    $off = max(0, (int)($_GET['offset'] ?? 0));
    if ($off === 0 && (int)($_SESSION['md_maint_' . $wid] ?? 0) < time() - 600) { $_SESSION['md_maint_' . $wid] = time(); try { media_sync_ai($wid); } catch (Throwable $e) {} try { media_purge_old($wid); } catch (Throwable $e) {} }
    $loc = in_array($_GET['loc'], ['all', 'folder', 'recent', 'star', 'image', 'video', 'doc', 'trash'], true) ? $_GET['loc'] : 'all';
    [$items, $total] = media_query($wid, $loc, mb_substr((string)($_GET['f'] ?? ''), 0, 120), mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100), (string)($_GET['sort'] ?? 'date'), (int)($_GET['dir'] ?? -1), $off, (int)($_GET['limit'] ?? 200));
    $json(['ok' => true, 'items' => $items, 'total' => $total, 'offset' => $off] + ($off === 0 ? ['folders' => media_folders($wid), 'counts' => media_counts($wid), 'usage' => media_usage($wid), 'usageTrash' => media_usage_trash($wid), 'free' => (int)(@disk_free_space(UPLOADS_DIR) ?: -1), 'max' => media_max_bytes()] : []));
}
if (($_GET['ajax'] ?? '') === 'list') {
    try { media_sync_ai($wid); } catch (Throwable $e) {}
    try { media_purge_old($wid); } catch (Throwable $e) {}
    $json(['ok' => true, 'trash' => media_list($wid, ['trash' => true]), 'items' => media_list($wid, ['folder' => (string)($_GET['folder'] ?? '*'), 'kind' => (string)($_GET['kind'] ?? ''), 'q' => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100)]),
        'folders' => media_folders($wid), 'usage' => media_usage($wid), 'max' => media_max_bytes()]);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string)($_POST['action'] ?? '');
    $fclean = function ($v) { $parts = array_filter(array_map(function ($x) { return trim(str_replace('\\', '', $x)); }, explode('/', (string)$v)), function ($x) { return $x !== '' && $x !== '.' && $x !== '..'; }); return mb_substr(implode('/', $parts), 0, 120); };
    $fkey = 'media_folders_' . $wid; $fall = function () use ($fkey) { return (array)json_decode((string)setting($fkey, '[]'), true); };
    if (!can('posts.create')) $json(['ok' => false, 'error' => t('مش مسموحلك تعدّل المكتبة.')]);
    if ($act === 'upload') {
        $items = []; $errs = [];
        $files = $_FILES['files'] ?? null;
        if ($files && is_array($files['name'])) {
            foreach ($files['name'] as $i => $n) {
                try { $items[] = media_store_upload($wid, ['name' => $n, 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]], $fclean($_POST['folder'] ?? '')); }
                catch (Throwable $e) { $errs[] = $n . ': ' . $e->getMessage(); }
            }
        }
        if ($items) log_activity('media.upload', (string)count($items));
        $json(['ok' => (bool)$items || !$errs, 'items' => $items, 'errors' => $errs]);
    }
    $id = (int)($_POST['id'] ?? 0); $ids = array_slice(array_map('intval', (array)($_POST['ids'] ?? ($id ? [$id] : []))), 0, 200);
    if ($act === 'derive') { // نسخة معدلة (قص/تصغير) من المتصفح: صورة جديدة جنب الأصل
        $src = media_get($wid, (int)($_POST['src'] ?? 0)); $f = $_FILES['file'] ?? null;
        if (!$src || !$f || !empty($src['deleted_at'])) $json(['ok' => false, 'error' => t('الملف مش موجود')]);
        try { $f['name'] = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 200) ?: $src['name']; $dest = isset($_POST['folder']) ? $fclean($_POST['folder']) : (string)$src['folder']; if ($dest !== (string)$src['folder'] && $dest !== '') { $fa = $fall(); if (!in_array($dest, $fa, true)) { $fa[] = $dest; save_setting($fkey, json_encode(array_values($fa), JSON_UNESCAPED_UNICODE)); } } $row = media_store_upload($wid, $f, $dest); $json(['ok' => true, 'item' => $row]); }
        catch (Throwable $e) { $json(['ok' => false, 'error' => $e->getMessage()]); }
    }
    $mdGone = t('الملف لم يعد موجودًا. حدّث الصفحة.');
    if ($act === 'rename') { $n = mb_substr(trim((string)preg_replace('/[\x00-\x1f\/\\\\]+/u', '', (string)($_POST['name'] ?? ''))), 0, 255); if ($n === '') $json(['ok' => false, 'error' => t('اكتب اسمًا للملف.')]);
        $cur = media_get($wid, $id); if (!$cur || !empty($cur['deleted_at'])) $json(['ok' => false, 'error' => $mdGone]);
        $oe = pathinfo((string)$cur['name'], PATHINFO_EXTENSION); if ($oe !== '' && strcasecmp(pathinfo($n, PATHINFO_EXTENSION), $oe) !== 0) $n = mb_substr($n, 0, 250 - mb_strlen($oe)) . '.' . $oe; // الامتداد يبقى كما هو
        $dq = db()->prepare('SELECT 1 FROM media_files WHERE workspace_id = ? AND folder = ? AND name = ? AND id <> ? AND deleted_at IS NULL LIMIT 1'); $dq->execute([$wid, (string)$cur['folder'], $n, $id]); if ($dq->fetchColumn()) $json(['ok' => false, 'error' => t('يوجد ملف بهذا الاسم في المجلد نفسه.')]);
        db()->prepare('UPDATE media_files SET name = ? WHERE workspace_id = ? AND id = ? AND deleted_at IS NULL')->execute([$n, $wid, $id]); $json(['ok' => true, 'name' => $n]); }
    if ($act === 'tags') { $cur = media_get($wid, $id); if (!$cur || !empty($cur['deleted_at'])) $json(['ok' => false, 'error' => $mdGone]); db()->prepare('UPDATE media_files SET tags = ? WHERE workspace_id = ? AND id = ? AND deleted_at IS NULL')->execute([mb_substr(trim((string)($_POST['tags'] ?? '')), 0, 500), $wid, $id]); $json(['ok' => true]); }
    if ($act === 'move') { $f = $fclean($_POST['folder'] ?? ''); $hit = 0; foreach ($ids as $x) { $cur = media_get($wid, $x); if ($cur && empty($cur['deleted_at'])) { $hit++; db()->prepare('UPDATE media_files SET folder = ? WHERE workspace_id = ? AND id = ? AND deleted_at IS NULL')->execute([$f, $wid, $x]); } } if (!$hit) $json(['ok' => false, 'error' => $mdGone]); $json(['ok' => true, 'moved' => $hit]); }
    if ($act === 'delete') { media_trash($wid, $ids); log_activity('media.trash', (string)count($ids)); $json(['ok' => true]); }
    if ($act === 'restore') { media_restore($wid, $ids); $json(['ok' => true]); }
    if (in_array($act, ['purge', 'empty_trash'], true) && !can('posts.manage') && !is_ws_owner()) $json(['ok' => false, 'error' => t('الحذف النهائي متاح للمدير فقط.')]);
    if ($act === 'purge') { $pn = 0; foreach ($ids as $x) { $r = media_get($wid, $x); if ($r && $r['deleted_at']) { media_delete($wid, $x); $pn++; } } if ($pn) log_activity('media.delete', (string)$pn); $json(['ok' => true, 'n' => $pn]); }
    if ($act === 'empty_trash') { $st = db()->prepare('SELECT id FROM media_files WHERE workspace_id = ? AND deleted_at IS NOT NULL'); $st->execute([$wid]); $n0 = 0; foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $x) { if (media_delete($wid, (int)$x) !== false) $n0++; } if ($n0) log_activity('media.delete', t('تفريغ السلة: %s', $n0)); $json(['ok' => true]); }
    if ($act === 'star') { $on = !empty($_POST['on']) ? 1 : 0; foreach ($ids as $x) db()->prepare('UPDATE media_files SET starred = ? WHERE workspace_id = ? AND id = ? AND deleted_at IS NULL')->execute([$on, $wid, $x]); $json(['ok' => true]); }
    if ($act === 'folder_rename') { // بيغيّر الفولدر وكل اللي جواه
        $old = $fclean($_POST['from'] ?? ''); $new = $fclean($_POST['to'] ?? ''); if ($old === '' || $new === '') $json(['ok' => false, 'error' => t('اكتب اسمًا صالحًا للمجلد.')]);
        if ($new !== $old) { $ex = db()->prepare('SELECT 1 FROM media_files WHERE workspace_id = ? AND (BINARY folder = ? OR BINARY folder LIKE ?) LIMIT 1'); $ex->execute([$wid, $new, addcslashes($new, '%_\\') . '/%']); if (in_array($new, $fall(), true) || $ex->fetchColumn()) $json(['ok' => false, 'error' => t('يوجد مجلد بهذا الاسم بالفعل.')]); }
        try { db()->prepare("UPDATE media_shares SET folder = CONCAT(?, SUBSTRING(folder, ?)) WHERE workspace_id = ? AND (BINARY folder = ? OR BINARY folder LIKE ?)")->execute([$new, mb_strlen($old) + 1, $wid, $old, addcslashes($old, '%_\\') . '/%']); } catch (Throwable $e) {} // روابط المشاركة تمشي مع الفولدر
        db()->prepare("UPDATE media_files SET folder = CONCAT(?, SUBSTRING(folder, ?)) WHERE workspace_id = ? AND (BINARY folder = ? OR BINARY folder LIKE ?)")->execute([$new, mb_strlen($old) + 1, $wid, $old, addcslashes($old, '%_\\') . '/%']);
        $all = array_map(function ($f) use ($old, $new) { return $f === $old || strpos($f, $old . '/') === 0 ? $new . substr($f, strlen($old)) : $f; }, $fall());
        save_setting($fkey, json_encode(array_values(array_unique($all)), JSON_UNESCAPED_UNICODE)); $json(['ok' => true, 'folder' => $new]);
    }
    if ($act === 'folder_delete') { // الملفات اللي جواه بتطلع للفولدر الأب، مش بتتمسح
        $old = $fclean($_POST['folder'] ?? ''); if ($old === '') $json(['ok' => false]); $parent = strpos($old, '/') !== false ? substr($old, 0, strrpos($old, '/')) : '';
        // الفولدرات الفرعية بتطلع مستوى واحد بنفس ترتيبها (مش كلها بتتفرد في الأب)
        $pre = $parent === '' ? '' : $parent . '/';
        try { db()->prepare("DELETE FROM media_shares WHERE workspace_id = ? AND BINARY folder = ?")->execute([$wid, $old]); $sq = db()->prepare("SELECT id, folder FROM media_shares WHERE workspace_id = ? AND BINARY folder LIKE ?"); $sq->execute([$wid, addcslashes($old, '%_\\') . '/%']); foreach ($sq->fetchAll() as $shr) { $dst = $pre . substr((string)$shr['folder'], strlen($old) + 1); $ex = db()->prepare('SELECT 1 FROM media_files WHERE workspace_id = ? AND (BINARY folder = ? OR BINARY folder LIKE ?) LIMIT 1'); $ex->execute([$wid, $dst, addcslashes($dst, '%_\\') . '/%']); if ($ex->fetchColumn() || in_array($dst, $fall(), true)) db()->prepare('DELETE FROM media_shares WHERE id = ?')->execute([(int)$shr['id']]); else db()->prepare('UPDATE media_shares SET folder = ? WHERE id = ?')->execute([$dst, (int)$shr['id']]); } } catch (Throwable $e) {} /* الفولدرات الفرعية بتطلع لفوق ومعاها روابطها */ // روابط مشاركة الفولدر المحذوف تتقفل
        db()->prepare("UPDATE media_files SET folder = CASE WHEN BINARY folder = ? THEN ? ELSE CONCAT(?, SUBSTRING(folder, ?)) END WHERE workspace_id = ? AND (BINARY folder = ? OR BINARY folder LIKE ?)")->execute([$old, $parent, $pre, mb_strlen($old) + 2, $wid, $old, addcslashes($old, '%_\\') . '/%']);
        $all = []; foreach ($fall() as $f) { if ($f === $old) continue; $all[] = strpos($f, $old . '/') === 0 ? $pre . substr($f, strlen($old) + 1) : $f; }
        save_setting($fkey, json_encode(array_values(array_unique($all)), JSON_UNESCAPED_UNICODE)); $json(['ok' => true, 'folder' => $parent]);
    }
    if ($act === 'folder') {
        $f = $fclean($_POST['name'] ?? ''); if ($f === '') $json(['ok' => false]);
        $all = (array)json_decode((string)setting('media_folders_' . $wid, '[]'), true); if (!in_array($f, $all, true)) $all[] = $f;
        save_setting('media_folders_' . $wid, json_encode(array_values($all), JSON_UNESCAPED_UNICODE)); $json(['ok' => true, 'folder' => $f]);
    }
    if ($act === 'ai_tag') {
        if (!can('ai.use') || !function_exists('ai_connection') || !ai_connection()) $json(['ok' => false, 'error' => t('اربط مزود ذكاء اصطناعي الأول من صفحة التكاملات.')]);
        $out = []; $errs = [];
        foreach (array_slice($ids, 0, 5) as $x) { try { $out[] = media_ai_tag($wid, $x, !empty($_POST['rename'])); } catch (Throwable $e) { $errs[] = $e->getMessage(); } }
        if ($out) log_activity('media.ai_tag', (string)count($out));
        $json(['ok' => (bool)$out || !$errs, 'items' => $out, 'errors' => $errs]);
    }
    if ($act === 'share_create') {
        $f = $fclean($_POST['folder'] ?? ''); $days = max(0, min(365, (int)($_POST['days'] ?? 7)));
        if ($f !== '' && !isset(media_folders($wid)[$f])) { $sub = false; foreach (array_keys(media_folders($wid)) as $ff) if (strpos((string)$ff, $f . '/') === 0) { $sub = true; break; } if (!$sub) $json(['ok' => false, 'error' => t('هذا المجلد غير موجود.')]); }
        $sh = media_share_create($wid, $f, $days, !empty($_POST['dl'])); log_activity('media.share', $f); $json(['ok' => true] + $sh);
    }
    if ($act === 'share_revoke') { $q = db()->prepare('DELETE FROM media_shares WHERE workspace_id = ? AND id = ?'); $q->execute([$wid, (int)($_POST['sid'] ?? 0)]); if ($q->rowCount()) log_activity('media.share_revoke', (string)(int)$_POST['sid']); $json(['ok' => true]); }
    if ($act === 'public') {
        $err = null; $z = zernio_or_null($err); if (!$z) $json(['ok' => false, 'error' => t('خدمة النشر غير مربوطة. اربط حسابات التواصل أولًا لإنشاء رابط عام.')]);
        $out = [];
        $ctx = preg_replace('/[^a-z_]/', '', (string)($_POST['ctx'] ?? 'link')) ?: 'link';
        try { foreach ($ids as $x) $out[$x] = media_public_url($z, $wid, $x, $ctx, mb_substr((string)($_POST['ref'] ?? ''), 0, 200)); } catch (Throwable $e) { $json(['ok' => false, 'error' => $e->getMessage(), 'urls' => $out]); }
        $json(['ok' => true, 'urls' => $out]);
    }
    $json(['ok' => false, 'error' => t('طلب غير معروف.')]);
}

render(t('مكتبة الوسائط'), 'media', function () {
    ?>
    <div id="media-page" data-media-page="1" class="min-h-[60vh]"><div class="card p-8 text-center text-sm text-ink-500"><?= e(t('بيحمّل...')) ?></div></div>
    <script>document.addEventListener('DOMContentLoaded', function () { window.mediaLoad(function () { window.Media.page(document.getElementById('media-page')); }); });</script>
    <?php
}, ['full' => true]);
