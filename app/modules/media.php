<?php
/**
 * مكتبة الوسائط: صور وفيديو وملفات لكل شركة.
 * الملفات متخزنة في uploads/media/{wid}/ (مقفول للعامة) وبتتعرض للمستخدم المسجل من ?p=media&file=ID.
 * لما ملف يتستخدم في منشور أو إعلان، بيترفع لزيرنيو مرة واحدة ويتحفظ رابطه العام (public_url).
 */

function media_dir(int $wid): string { return UPLOADS_DIR . '/media/' . $wid; }

/** الأنواع المسموحة (من محتوى الملف، مش الامتداد) */
function media_types(): array
{
    return ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm',
        'application/pdf' => 'pdf', 'text/plain' => 'txt', 'text/csv' => 'csv',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx', 'application/zip' => 'zip', 'audio/mpeg' => 'mp3'];
}

function media_kind(string $mime): string
{
    return strpos($mime, 'image/') === 0 ? 'image' : (strpos($mime, 'video/') === 0 ? 'video' : (strpos($mime, 'audio/') === 0 ? 'audio' : 'doc'));
}

/** أقصى حجم رفع فعلي على السيرفر */
function media_max_bytes(): int
{
    $b = function ($v) { $v = trim((string)$v); $n = (float)$v; switch (strtolower(substr($v, -1))) { case 'g': $n *= 1024; case 'm': $n *= 1024; case 'k': $n *= 1024; } return (int)$n; };
    $a = $b(ini_get('upload_max_filesize') ?: '2M'); $p = $b(ini_get('post_max_size') ?: '8M');
    return min($a ?: PHP_INT_MAX, $p ? $p - 65536 : PHP_INT_MAX, 2048 * 1024 * 1024); // سقف 2 جيجا؛ post_max_size=0 يعني بلا حد عملي
}

function media_row(array $r): array
{
    static $lk = []; $w0 = (int)$r['workspace_id']; $lk[$w0] = $lk[$w0] ?? media_locks($w0);
    $rv = (int)($r['rev'] ?? 0) ? ['r' => (int)$r['rev']] : []; // محتوى استُبدل: رابط جديد فلا يعرض المتصفح القديم
    return ['lock' => isset($lk[$w0]['f'][(int)$r['id']]), 'label' => (int)($r['label'] ?? 0), 'state' => (string)($r['state'] ?? ''), 'note' => (string)($r['note'] ?? ''), 'rights' => (string)($r['rights_until'] ?? ''), 'rev' => (int)($r['rev'] ?? 0), 'id' => (int)$r['id'], 'folder' => (string)$r['folder'], 'name' => (string)$r['name'], 'mime' => (string)$r['mime'], 'kind' => media_kind((string)$r['mime']),
        'size' => (int)$r['size'], 'w' => $r['width'] !== null ? (int)$r['width'] : null, 'h' => $r['height'] !== null ? (int)$r['height'] : null,
        'by' => (int)($r['uploaded_by'] ?? 0), 'vt' => strpos((string)$r['mime'], 'video/') === 0 && is_file(media_dir((int)$r['workspace_id']) . '/thumbs/' . (int)$r['id'] . 'v.jpg'), // للفيديو صورة مصغرة
        'url' => url('media', ['file' => $r['id']] + $rv), 'thumb' => url('media', ['file' => $r['id'], 'thumb' => 1, 'v' => 3] + $rv), 'public' => $r['public_url'] ?: null, 'tags' => (string)($r['tags'] ?? ''), 'at' => (string)$r['created_at'], 'ts' => (int)strtotime((string)$r['created_at']),
        'desc' => (string)($r['ai_desc'] ?? ''), 'ai' => !empty($r['ai_at']), 'star' => !empty($r['starred']), 'del' => !empty($r['deleted_at']) ? (string)$r['deleted_at'] : null, 'delTs' => !empty($r['deleted_at']) ? (int)strtotime((string)$r['deleted_at']) : 0];
}

/** أحمد = احمد، صورة = صوره، على = علي، وبلا تشكيل ولا تطويل: للكلمة المبحوث عنها وللعمود معًا */
const MEDIA_AR = ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ـ' => '', 'ً' => '', 'ٌ' => '', 'ٍ' => '', 'َ' => '', 'ُ' => '', 'ِ' => '', 'ّ' => '', 'ْ' => ''];
function media_q(string $q, array &$w, array &$a, array $cols = ['name', 'tags', 'ai_desc']): void
{
    $n = strtr($q, MEDIA_AR); if ($n === '') $n = $q; $ar = (bool)preg_match('/\p{Arabic}/u', $q); $o = [];
    foreach ($cols as $c) { if ($ar) foreach (MEDIA_AR as $x => $y) $c = "REPLACE($c, '$x', '$y')"; $o[] = "$c LIKE ?"; $a[] = '%' . addcslashes($n, '%_\\') . '%'; }
    $w[] = '(' . implode(' OR ', $o) . ')';
}

function media_list(int $wid, array $f = []): array
{
    $w = ['workspace_id = ?', !empty($f['trash']) ? 'deleted_at IS NOT NULL' : 'deleted_at IS NULL']; $a = [$wid];
    if (isset($f['folder']) && $f['folder'] !== '*') { $w[] = 'folder = ?'; $a[] = (string)$f['folder']; }
    if (!empty($f['kind'])) { $m = ['image' => 'image/%', 'video' => 'video/%', 'audio' => 'audio/%'][$f['kind']] ?? null; if ($m) { $w[] = 'mime LIKE ?'; $a[] = $m; } elseif ($f['kind'] === 'doc') { $w[] = "mime NOT LIKE 'image/%' AND mime NOT LIKE 'video/%' AND mime NOT LIKE 'audio/%'"; } }
    if (!empty($f['q'])) media_q((string)$f['q'], $w, $a);
    $st = db()->prepare('SELECT * FROM media_files WHERE ' . implode(' AND ', $w) . ' ORDER BY created_at DESC, id DESC LIMIT ' . max(1, min(5000, (int)($f['limit'] ?? 500))));
    $st->execute($a);
    return array_map('media_row', $st->fetchAll());
}

function media_folders(int $wid): array
{
    $st = db()->prepare("SELECT MIN(folder) folder, COUNT(*) n FROM media_files WHERE workspace_id = ? AND deleted_at IS NULL GROUP BY folder");
    $st->execute([$wid]);
    $out = []; foreach ($st->fetchAll() as $r) $out[(string)$r['folder']] = (int)$r['n'];
    foreach ((array)json_decode((string)setting('media_folders_' . $wid, '[]'), true) as $f) if (!isset($out[$f])) $out[$f] = 0; // فولدرات فاضية
    ksort($out); return $out;
}

/** فولدرات الشركة المسجلة (تبقى ظاهرة ولو فرغت). التعديل بقفل حتى لا يضيع مجلد عند حفظين متزامنين */
function media_folders_edit(int $wid, callable $fn): void
{
    setting_json_edit('media_folders_' . $wid, function (array $k) use ($fn) { return array_values(array_unique(array_filter(array_map('strval', (array)$fn($k)), 'strlen'))); });
}
function media_folders_keep(int $wid, array $folders): void
{
    $folders = array_values(array_unique(array_filter(array_map('strval', $folders), 'strlen'))); if (!$folders) return;
    $have = array_map('strval', (array)json_decode((string)setting('media_folders_' . $wid, '[]'), true)); if (!array_diff($folders, $have)) return;
    media_folders_edit($wid, function (array $k) use ($folders) { return array_merge($k, $folders); });
}
function media_folder_exists(int $wid, string $f): bool
{
    if ($f === '') return true;
    foreach (array_keys(media_folders($wid)) as $x) if ((string)$x === $f || strpos((string)$x, $f . '/') === 0) return true;
    $st = db()->prepare('SELECT 1 FROM media_files WHERE workspace_id = ? AND (folder = ? OR folder LIKE ?) LIMIT 1'); $st->execute([$wid, $f, addcslashes($f, '%_\\') . '/%']); return (bool)$st->fetchColumn();
}
/** اسم غير مكرر داخل المجلد: «صورة (2).jpg» */
function media_free_name(int $wid, string $folder, string $name, int $except = 0): string
{
    $st = db()->prepare('SELECT 1 FROM media_files WHERE workspace_id = ? AND folder = ? AND name = ? AND id <> ? AND deleted_at IS NULL LIMIT 1');
    $e = pathinfo($name, PATHINFO_EXTENSION); $e = $e !== '' && mb_strlen($e) <= 5 ? '.' . $e : ''; $b = $e !== '' ? mb_substr($name, 0, mb_strlen($name) - mb_strlen($e)) : $name; $n = $name;
    for ($i = 2; $i < 1000; $i++) { $st->execute([$wid, $folder, $n, $except]); if (!$st->fetchColumn()) return $n; $n = mb_substr($b, 0, 240) . ' (' . $i . ')' . $e; }
    return mb_substr($b, 0, 230) . ' ' . bin2hex(random_bytes(3)) . $e;
}

/** صفوف عدة ملفات في استعلام واحد: رقم الملف => صفه، بترتيب الأرقام المرسلة */
function media_rows(int $wid, array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); $by = [];
    foreach (array_chunk($ids, 500) as $c) { $st = db()->prepare('SELECT * FROM media_files WHERE workspace_id = ? AND id IN (' . media_in($c) . ')'); $st->execute(array_merge([$wid], $c)); foreach ($st->fetchAll() as $r) $by[(int)$r['id']] = $r; }
    $o = []; foreach ($ids as $i) if (isset($by[$i])) $o[$i] = $by[$i]; return $o;
}
function media_in(array $a): string { return implode(',', array_fill(0, count($a), '?')); }

/** مجلد موجود يختلف عن الاسم المطلوب بحالة الأحرف وحدها (Ads وads)، أو ''. $skip: مجلد لا يُحسب هو وما بداخله */
function media_folder_twin(int $wid, string $f, string $skip = ''): string
{
    $l = mb_strtolower($f); $n = substr_count($f, '/') + 1;
    foreach (array_keys(media_folders($wid)) as $x) { $x = (string)$x; if ($skip !== '' && ($x === $skip || strpos($x, $skip . '/') === 0)) continue;
        $p = implode('/', array_slice(explode('/', $x), 0, $n)); if ($p !== $f && mb_strtolower($p) === $l) return $p; }
    return '';
}
/** المسار نفسه بحالة أحرف المجلدات الموجودة، فلا يتكرر مجلد عند الرفع */
function media_folder_canon(int $wid, string $f): string
{
    if ($f === '' || media_folder_exists($wid, $f)) return $f;
    $o = ''; foreach (explode('/', $f) as $p) { $x = ($o !== '' ? $o . '/' : '') . $p; $t = media_folder_exists($wid, $x) ? '' : media_folder_twin($wid, $x); $o = $t !== '' ? $t : $x; }
    return $o;
}
/** المجلدات التلقائية: لكل مجلد اسم واحد محفوظ مهما كانت لغة من أنشأه، ويُترجم عند العرض */
const MEDIA_AUTO = [['المنشورات', 'Posts'], ['الإعلانات', 'Ads'], ['الرسائل', 'Messages'], ['من لينكات', 'From links'], ['مرفقات البريد', 'Email attachments'], ['الصور المرجعية', 'References']];
function media_auto_name(int $wid, string $f): string
{
    foreach (MEDIA_AUTO as [$ar, $en]) if (($f === $ar || $f === $en) && !media_folder_exists($wid, $f)) { $o = $f === $ar ? $en : $ar; if (media_folder_exists($wid, $o)) return $o; }
    return $f;
}
/** اسم كل مجلد تلقائي بلغة العضو */
function media_auto_labels(): array
{
    return ['AI Generated' => t('صور الذكاء الاصطناعي'), 'Designs' => t('التصاميم'), 'Stock Photos' => t('صور مجانية'), 'Stock Videos' => t('فيديوهات مجانية'), 'Posts' => t('المنشورات'), 'المنشورات' => t('المنشورات'), 'الإعلانات' => t('الإعلانات'), 'Ads' => t('الإعلانات'), 'من لينكات' => t('من روابط'), 'From links' => t('من روابط'), 'References' => t('الصور المرجعية'), 'الصور المرجعية' => t('الصور المرجعية'),
        'Messages' => t('الرسائل'), 'الرسائل' => t('الرسائل'), 'Email attachments' => t('مرفقات البريد'), 'مرفقات البريد' => t('مرفقات البريد')];
}

function media_get(int $wid, int $id): ?array
{
    $st = db()->prepare('SELECT * FROM media_files WHERE workspace_id = ? AND id = ?');
    $st->execute([$wid, $id]);
    return $st->fetch() ?: null;
}

/** يفحص ملفًا مرفوعًا ويعيد نوعه، أو يرمي استثناء برسالة واضحة */
function media_check_upload(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException(in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? t('الملف أكبر من المسموح على السيرفر (%s).', media_fmt_size(media_max_bytes())) : t('الرفع فشل، جرّب تاني.'));
    }
    if (!is_uploaded_file($file['tmp_name'])) throw new RuntimeException(t('الرفع فشل، جرّب تاني.'));
    if (!filesize($file['tmp_name'])) throw new RuntimeException(t('الملف فارغ، حجمه صفر.'));
    $mime = (string)(mime_content_type($file['tmp_name']) ?: '');
    if ($mime === 'application/octet-stream' && preg_match('/\.(docx|xlsx|pptx)$/i', (string)$file['name'])) $mime = array_search(strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)), media_types(), true) ?: $mime;
    $types = media_types();
    if ($mime === 'image/svg+xml' || preg_match('/\.svgz?$/i', (string)$file['name'])) throw new RuntimeException(t('صيغة SVG غير مدعومة. صدّر الشعار بصيغة PNG بخلفية شفافة ثم ارفعه.'));
    if (!isset($types[$mime])) throw new RuntimeException(t('نوع هذا الملف غير مدعوم. المسموح: صور (JPG, PNG, GIF, WebP)، فيديو (MP4, MOV, WebM)، صوت MP3، وملفات PDF, Word, Excel, PowerPoint, CSV, TXT, ZIP.'));
    return $mime;
}
/** حفظ ملف مرفوع. بيرجع الصف أو يرمي استثناء برسالة واضحة */
function media_store_upload(int $wid, array $file, string $folder = ''): array
{
    return media_store_path($wid, $file['tmp_name'], (string)$file['name'], media_check_upload($file), $folder, true);
}

/** بصمة الملفات القديمة التي رُفعت قبل حفظ البصمة: 50 في الجولة من القرص، والأكبر من 50 م.ب يُترك. يتقدم المؤشر فلا يُعاد فحص المتروك */
function media_hash_old(int $wid, int $lim = 50): int
{
    $k = 'media_sha_at_' . $wid; $at = (int)setting($k, '0'); $n = 0;
    $st = db()->prepare('SELECT * FROM media_files WHERE workspace_id = ? AND id > ? AND sha1 IS NULL ORDER BY id LIMIT ' . $lim); $st->execute([$wid, $at]); $rs = $st->fetchAll(); if (!$rs) return 0;
    $up = db()->prepare('UPDATE media_files SET sha1 = ? WHERE id = ? AND sha1 IS NULL');
    foreach ($rs as $r) { $at = (int)$r['id']; $p = media_file_path($wid, $r); if (is_file($p) && filesize($p) <= 50 * 1048576 && ($h = @sha1_file($p))) { $up->execute([$h, $at]); $n++; } }
    save_setting($k, (string)$at); return $n;
}
/** حفظ ملف من مسار على السيرفر (رفع أو ملف مولد) */
function media_store_path(int $wid, string $src, string $name, string $mime, string $folder = '', bool $uploaded = false): array
{
    $dir = media_dir($wid); if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $folder = media_auto_name($wid, mb_substr(trim($folder), 0, 120)); $hash = @sha1_file($src); $lk = $hash ? 'md_' . $wid . '_' . substr($hash, 0, 32) : '';
    if ($lk) { try { $q = db()->prepare('SELECT GET_LOCK(?, 10)'); $q->execute([$lk]); $q->fetchColumn(); } catch (Throwable $e) {} } // الملف نفسه من نافذتين في اللحظة نفسها: نسخة واحدة
    try { return media_store_path_do($wid, $src, $name, $mime, $folder, $uploaded, $hash ?: ''); }
    finally { if ($lk) { try { $q = db()->prepare('SELECT RELEASE_LOCK(?)'); $q->execute([$lk]); $q->fetchColumn(); } catch (Throwable $e) {} } }
}
function media_store_path_do(int $wid, string $src, string $name, string $mime, string $folder, bool $uploaded, string $hash): array
{
    $dir = media_dir($wid); $lost = 0;
    // نفس الملف اترفع قبل كده؟ نرجّع القديم بدل نسخة مكررة (الموجود أولى من اللي في السلة)
    if ($hash !== '') {
        $st = db()->prepare('SELECT * FROM media_files WHERE workspace_id = ? AND sha1 = ? ORDER BY (deleted_at IS NULL) DESC, id LIMIT 1'); $st->execute([$wid, $hash]); $old = $st->fetch();
        if ($old && !is_file(media_file_path($wid, $old))) $lost = (int)$old['id']; // السجل ملفه ضايع: نرجّع الملف لنفس السجل عشان اللي بيستخدمه يفضل شغال
        elseif ($old) {
            if ($uploaded) @unlink($src);
            if (!empty($old['deleted_at'])) { $nn = media_free_name($wid, $folder, (string)$old['name'], (int)$old['id']); db()->prepare('UPDATE media_files SET deleted_at = NULL, folder = ?, name = ? WHERE id = ?')->execute([$folder, $nn, $old['id']]); media_folders_keep($wid, [$folder]); mdx_db(); mdx_log($wid, [(int)$old['id']], 'restore'); log_activity('media.restore', $nn); return media_row(media_get($wid, (int)$old['id'])) + ['dup' => true, 'back' => true, 'dupElse' => false]; }
            return media_row($old) + ['dup' => true, 'dupElse' => (string)$old['folder'] !== $folder];
        }
    }
    $ext = media_types()[$mime] ?? 'bin';
    $fn = date('Ymd') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = $dir . '/' . $fn;
    $ok = $uploaded ? move_uploaded_file($src, $dest) : copy($src, $dest);
    if (!$ok) throw new RuntimeException(t('ما قدرناش نحفظ الملف على السيرفر.'));
    @chmod($dest, 0640); media_strip_file($dest, $mime); // المكان والجهاز لا يبقيان في الملف. البصمة تبقى لما رُفع، فيُعرف تكراره
    $w = $h = null;
    if (media_kind($mime) === 'image' && ($sz = @getimagesize($dest))) { $w = (int)$sz[0]; $h = (int)$sz[1]; if (media_orient($dest, $mime) >= 5) [$w, $h] = [$h, $w]; } // المقاس كما يظهر، لا كما خزنته الكاميرا
    $clean = trim((string)preg_replace('/[\x00-\x1f\/\\\\]+/u', '', $name)) ?: $fn;
    try {
        if ($lost) { db()->prepare('UPDATE media_files SET path = ?, mime = ?, size = ?, width = ?, height = ?, folder = ?, deleted_at = NULL WHERE id = ?')->execute([$fn, $mime, (int)filesize($dest), $w, $h, $folder, $lost]); $nid = $lost; }
        else {
            $st = db()->prepare('INSERT INTO media_files (workspace_id, folder, name, mime, size, width, height, path, uploaded_by, sha1) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $st->execute([$wid, $folder, media_free_name($wid, $folder, mb_substr($clean, 0, 255)), $mime, (int)filesize($dest), $w, $h, $fn, function_exists('current_user') ? ((int)(current_user()['id'] ?? 0) ?: null) : null, $hash ?: null]);
            $nid = (int)db()->lastInsertId();
        }
    } catch (Throwable $e) { @unlink($dest); throw $e; } // لا نترك ملفًا بلا سجل
    return media_row(media_get($wid, $nid));
}

/** اتجاه الصورة من بيانات الكاميرا (EXIF): 1 = كما هي، 5 فأكثر = العرض والارتفاع متبادلان */
function media_orient(string $path, string $mime): int
{
    if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) return 1;
    $x = @exif_read_data($path); $o = (int)($x['Orientation'] ?? 1); return $o >= 1 && $o <= 8 ? $o : 1;
}
/** تدوير صورة GD لتظهر معتدلة */
function media_turn($im, int $o)
{
    $deg = [3 => 180, 4 => 180, 5 => -90, 6 => -90, 7 => 90, 8 => 90][$o] ?? 0;
    if ($deg) { $r = imagerotate($im, $deg, 0); if ($r) { imagedestroy($im); $im = $r; } }
    if (in_array($o, [2, 4, 5, 7], true)) imageflip($im, IMG_FLIP_HORIZONTAL);
    return $im;
}
/** نوع محتوى الملف المرسل فعلًا: المصغرة قد تكون WebP أو PNG أو JPEG مهما كان نوع الأصل */
function media_thumb_mime(string $p, array $r): string
{
    if (strpos($p, '/thumbs/') === false) return (string)$r['mime'];
    return ['png' => 'image/png', 'webp' => 'image/webp'][pathinfo($p, PATHINFO_EXTENSION)] ?? 'image/jpeg';
}

/** إرسال ملف من المكتبة (الصفحة والرابط العام): جزئي للفيديو، دون حجز الجلسة ودون مخازن مؤقتة */
function media_send(string $p, array $r, bool $thumb, bool $attach, int $age): void
{
    $size = (int)filesize($p); $etag = '"' . (int)$r['id'] . '-' . substr(md5(basename($p) . $size . (int)@filemtime($p)), 0, 14) . '"';
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    header('ETag: ' . $etag); header('Cache-Control: private, max-age=' . $age); header('X-Content-Type-Options: nosniff');
    header_remove('Pragma'); header_remove('Expires');
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
    $kind = media_kind((string)$r['mime']); $inline = $kind !== 'doc' || $r['mime'] === 'application/pdf';
    header('Content-Type: ' . media_thumb_mime($p, $r));
    header('Content-Disposition: ' . ($inline && !$attach ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode((string)$r['name']));
    if (!$inline) header('Content-Security-Policy: sandbox');
    header('Accept-Ranges: bytes'); $from = 0; $to = $size - 1;
    if (!$thumb && $size > 0 && preg_match('/^bytes=(\d*)-(\d*)$/', (string)($_SERVER['HTTP_RANGE'] ?? ''), $m) && ($m[1] !== '' || $m[2] !== '')) {
        if ($m[1] === '') $from = max(0, $size - (int)$m[2]); else { $from = (int)$m[1]; if ($m[2] !== '') $to = min($to, (int)$m[2]); }
        if ($from > $to || $from >= $size) { http_response_code(416); header('Content-Range: bytes */' . $size); exit; }
        http_response_code(206); header('Content-Range: bytes ' . $from . '-' . $to . '/' . $size);
    }
    header('Content-Length: ' . ($to - $from + 1)); @set_time_limit(0);
    while (ob_get_level() > 0) @ob_end_clean();
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'HEAD') exit;
    $fh = fopen($p, 'rb'); if (!$fh) exit; fseek($fh, $from); $left = $to - $from + 1;
    while ($left > 0 && !feof($fh)) { $buf = fread($fh, (int)min(262144, $left)); if ($buf === false || $buf === '') break; echo $buf; $left -= strlen($buf); flush(); if (connection_aborted()) break; }
    fclose($fh); exit;
}

/** أسماء ومسارات ملفات الـ ZIP مع الفحص المسبق (العدد والحجم والمساحة) قبل كتابة أي شيء. $strip: مجلد يُحذف من أول المسار */
function media_zip_plan(int $wid, array $rows, int $max, string $strip = '', bool $clean = false): array
{
    $out = []; $miss = []; $used = []; $tot = 0;
    foreach ($rows as $r) {
        $p = $clean ? media_clean_path($wid, $r) : media_file_path($wid, $r); if (!is_file($p)) { $miss[] = (string)$r['name']; continue; }
        $tot += (int)filesize($p); $f = (string)$r['folder']; if ($strip !== '') $f = ltrim((string)substr($f, strlen($strip)), '/');
        $n = $base = ($f !== '' ? $f . '/' : '') . (preg_replace('/[\x00-\x1f\/\\\\]+/u', '_', (string)$r['name']) ?: 'file-' . (int)$r['id']); $k = 2;
        while (isset($used[mb_strtolower($n)])) $n = preg_replace('/(\.[^.\/]+)?$/', ' (' . $k++ . ')$1', $base, 1);
        $used[mb_strtolower($n)] = 1; $out[] = [$p, $n, media_kind((string)$r['mime'])];
    }
    $err = '';
    if (!class_exists('ZipArchive')) $err = t('تحميل الملفات المضغوطة غير متاح على الخادم.');
    elseif (!$out) $err = t('لا توجد ملفات صالحة للتحميل.');
    elseif ($tot > $max) $err = t('حجم الملفات %s، والحد الأقصى للتحميل دفعة واحدة %s. نزّلها على دفعات أصغر.', media_fmt_size($tot), media_fmt_size($max));
    elseif (($fr = @disk_free_space(sys_get_temp_dir())) && $fr < $tot * 1.1) $err = t('لا توجد مساحة كافية على الخادم لتجهيز الملف الآن. نزّل عددًا أقل من الملفات.');
    return ['files' => $out, 'missing' => $miss, 'size' => $tot, 'error' => $err];
}
function media_zip_send(array $plan, string $fname): void
{
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    @set_time_limit(0); ignore_user_abort(true); $tmp = (string)tempnam(sys_get_temp_dir(), 'mz'); register_shutdown_function(function () use ($tmp) { if (is_file($tmp)) @unlink($tmp); });
    $z = new ZipArchive(); $ok = $z->open($tmp, ZipArchive::OVERWRITE) === true;
    if ($ok) { foreach ($plan['files'] as $f) { $z->addFile($f[0], $f[1]); if ($f[2] !== 'doc') $z->setCompressionName($f[1], ZipArchive::CM_STORE); } // الصور والفيديو مضغوطة أصلًا
        if ($plan['missing']) $z->addFromString('_missing.txt', t('ملفات لم تُضف لأنها غير موجودة على الخادم:') . "\n" . implode("\n", $plan['missing'])); $ok = $z->close(); }
    if (!$ok || !is_file($tmp)) media_msg_page(500, t('تعذّر تجهيز الملف المضغوط. حاول مرة أخرى.'));
    while (ob_get_level() > 0) @ob_end_clean();
    header('Content-Type: application/zip'); header('Content-Length: ' . filesize($tmp)); header('Content-Disposition: attachment; filename="' . $fname . '.zip"');
    readfile($tmp); exit;
}
/** صفحة رسالة بسيطة (رابط منتهٍ، تحميل غير ممكن) */
function media_msg_page(int $code, string $msg): void
{
    while (ob_get_level() > 0) @ob_end_clean();
    http_response_code($code); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    echo pub_msg_html($code, $msg);
    exit;
}

/** رسالة خطأ آمنة للعرض: دون روابط أو تفاصيل تقنية، والأصل في سجل الخادم */
function media_err(Throwable $e): string
{
    error_log('media: ' . $e->getMessage());
    $m = trim((string)preg_replace('~https?://\S+|\b(sk|key|pk)[-_][\w-]{8,}|\{.*\}~su', '', $e->getMessage()));
    return $m !== '' && mb_strlen($m) <= 260 && !preg_match('/cURL|SQLSTATE|Stack trace|line \d+|undefined|Argument #/i', $m) ? $m : t('حدث خطأ، حاول مرة أخرى.');
}

/** صورة مصغرة 480px (JPEG) متخزنة جنب الملف. لو GD مش موجود بيرجع الأصل */
function media_thumb_path(int $wid, array $r): string
{
    $src = media_file_path($wid, $r);
    if (media_kind((string)$r['mime']) === 'video') { $v = media_dir($wid) . '/thumbs/' . (int)$r['id'] . 'v.jpg'; return is_file($v) ? $v : $src; }
    if (media_kind((string)$r['mime']) !== 'image' || !function_exists('imagecreatetruecolor') || (int)$r['size'] < 40000) return $src;
    $dir = media_dir($wid) . '/thumbs'; $id = (int)$r['id']; $t = $dir . '/' . $id . 'c.jpg'; $wp = function_exists('imagewebp'); $tp = $dir . '/' . $id . ($wp ? 'c.webp' : 'c.png');
    foreach ([$t, $dir . '/' . $id . 'c.webp', $dir . '/' . $id . 'c.png'] as $have) if (is_file($have)) return $have;
    $gi = @getimagesize($src); if (!$gi || $gi[0] * $gi[1] > 40000000) return $src; // صورة أبعادها ضخمة تقفل الذاكرة
    if ($gi[0] * $gi[1] > 12000000) @ini_set('memory_limit', '512M'); // صور الكاميرا الكبيرة تحتاج أكثر من الحد المعتاد
    $alpha = in_array($r['mime'], ['image/png', 'image/webp', 'image/gif'], true); $turn = media_orient($src, (string)$r['mime']);
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $fn = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp', 'image/gif' => 'imagecreatefromgif'][$r['mime']] ?? null;
    if (!$fn || !function_exists($fn) || !($im = @$fn($src))) return $src;
    if ($turn > 1) $im = media_turn($im, $turn);
    $w = imagesx($im); $h = imagesy($im); $k = min(1, 480 / max($w, $h)); $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
    $out = imagecreatetruecolor($nw, $nh);
    if ($alpha) { imagealphablending($out, false); imagesavealpha($out, true); imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127)); } else imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h); if ($alpha) { $seeThru = false; for ($y = 0; $y < $nh && !$seeThru; $y += 3) for ($x = 0; $x < $nw; $x += 3) if (((imagecolorat($out, $x, $y) >> 24) & 0x7F) > 8) { $seeThru = true; break; } if ($seeThru) { if ($wp) imagewebp($out, $tp, 80); else imagepng($out, $tp, 7); $t = $tp; } else imagejpeg($out, $t, 80); } /* PNG بلا شفافية يُحفظ JPEG أخف */ else imagejpeg($out, $t, 80); imagedestroy($im); imagedestroy($out);
    if (!is_file($t)) return $src;
    foreach (['.jpg', 'b.jpg', 'b.png', 'b.webp'] as $sx) if (is_file($dir . '/' . $id . $sx)) @unlink($dir . '/' . $id . $sx); // مصغرات النسخ السابقة
    if ($turn >= 5 && (int)$r['width'] === (int)$gi[0]) { try { db()->prepare('UPDATE media_files SET width = ?, height = ? WHERE id = ?')->execute([(int)$gi[1], (int)$gi[0], $id]); } catch (Throwable $e) {} } // ملفات قديمة سُجل مقاسها قبل التدوير
    return $t;
}

/** لقطة الفيديو التي التقطها المتصفح عند الرفع: يُعاد رسمها هنا فلا يُحفظ إلا صورة، ومعها مقاس الفيديو */
function media_video_thumb(int $wid, int $id, ?array $f, int $w = 0, int $h = 0): bool
{
    if (!$f || !is_string($f['tmp_name'] ?? null) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || filesize($f['tmp_name']) > 1048576 || !function_exists('imagecreatefromjpeg')) return false;
    $r = media_get($wid, $id); if (!$r || media_kind((string)$r['mime']) !== 'video') return false; $gi = @getimagesize($f['tmp_name']);
    if (!$gi || $gi[2] !== IMAGETYPE_JPEG || $gi[0] > 1000 || $gi[1] > 1000 || !($im = @imagecreatefromjpeg($f['tmp_name']))) return false;
    $dir = media_dir($wid) . '/thumbs'; if (!is_dir($dir)) @mkdir($dir, 0750, true); $ok = imagejpeg($im, $dir . '/' . $id . 'v.jpg', 80); imagedestroy($im);
    if ($ok && $r['width'] === null && $w > 0 && $h > 0 && $w <= 20000 && $h <= 20000) db()->prepare('UPDATE media_files SET width = ?, height = ? WHERE workspace_id = ? AND id = ?')->execute([$w, $h, $wid, $id]);
    return $ok;
}

/** ما سُجّل من ملفات مكتبة التوليد: سطر لكل ملف بجوار الملفات، لا قائمة طويلة في جدول الإعدادات الذي تحمّله كل صفحة */
function media_ai_done(int $wid): array
{
    $f = hf_lib_dir($wid) . '/.synced'; if (is_file($f)) return array_flip(file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
    $old = array_filter((array)json_decode((string)setting('media_ai_sync_' . $wid, '[]'), true), 'is_string');
    if (@file_put_contents($f, $old ? implode("\n", $old) . "\n" : '', LOCK_EX) !== false && $old) save_setting('media_ai_sync_' . $wid, '[]');
    return array_flip($old);
}
/** يسجّل ملفًا واحدًا من مكتبة التوليد في الوسائط دون قراءة المجلد كله. false: يُعاد في المزامنة التالية */
function media_ai_add(int $wid, string $b, ?array $done = null): bool
{
    $f = hf_lib_dir($wid) . '/' . basename($b); if (isset(($done ?? media_ai_done($wid))[$b]) || !is_file($f)) return false; $mime = (string)(mime_content_type($f) ?: '');
    try { if (isset(media_types()[$mime])) media_store_path($wid, $f, 'ai-' . $b, $mime, media_ai_folder()); } catch (Throwable $e) { error_log('media_ai_add: ' . $e->getMessage()); return false; }
    @file_put_contents(hf_lib_dir($wid) . '/.synced', $b . "\n", FILE_APPEND | LOCK_EX); return isset(media_types()[$mime]);
}
/** ضم صور الذكاء الاصطناعي المولدة (uploads/ai/{wid}) للمكتبة في فولدر لوحده */
function media_ai_folder(): string { return 'AI Generated'; } // أسماء الفولدرات التلقائية إنجليزي
function media_sync_ai(int $wid): int
{
    if (!function_exists('hf_lib_dir')) return 0;
    $files = glob(hf_lib_dir($wid) . '/*.{png,jpg,webp,mp4}', GLOB_BRACE) ?: []; if (!$files) return 0;
    $done = media_ai_done($wid); $n = 0;
    foreach ($files as $f) if (!isset($done[basename($f)]) && media_ai_add($wid, basename($f), $done) && ++$n >= 40) break;
    return $n;
}

function media_file_path(int $wid, array $r): string { return media_dir($wid) . '/' . basename((string)$r['path']); }

/** رابط عام للملف (للمنصات): بيترفع لزيرنيو أول مرة ويتحفظ */
/** روابط خدمة النشر المؤقتة تُمسح بعد 7 أيام من الرفع، ووقت الرفع داخل الرابط. نجددها بعد 3 أيام ليبقى وقت كافٍ للاستخدام */
function media_temp_old(string $u, int $days = 3): bool
{
    return preg_match('~/temp/(\d{13})_~', $u, $m) && (int)($m[1] / 1000) < time() - $days * 86400;
}
/** رابط مؤقت محفوظ في مسودة: يرجع رقم ملفه في المكتبة، بالرابط نفسه أو باسم الملف إن تجدد الرابط بعدها، أو 0 */
function media_by_public(int $wid, string $u): int
{
    if (!preg_match('~/temp/\d{13}_[0-9a-f]+_([^/?#]+)$~', $u, $m)) return 0;
    $q = db()->prepare('SELECT id FROM media_files WHERE workspace_id = ? AND deleted_at IS NULL AND public_url = ? LIMIT 1'); $q->execute([$wid, $u]); if ($id = (int)$q->fetchColumn()) return $id;
    $q = db()->prepare('SELECT id, public_url FROM media_files WHERE workspace_id = ? AND deleted_at IS NULL AND public_url LIKE ?'); $q->execute([$wid, '%' . addcslashes($m[1], '%_\\')]);
    $hit = array_filter($q->fetchAll(PDO::FETCH_ASSOC), function ($r) use ($m) { return preg_match('~/temp/\d{13}_[0-9a-f]+_' . preg_quote($m[1], '~') . '$~', (string)$r['public_url']); });
    return count($hit) === 1 ? (int)reset($hit)['id'] : 0; // ملفان بالاسم نفسه: لا نخمّن
}
function media_public_url(Zernio $z, int $wid, int $id, string $ctx = '', string $ref = ''): string
{
    $r = media_get($wid, $id); if (!$r || !empty($r['deleted_at'])) throw new RuntimeException(t('الملف مش موجود'));
    // رابط قديم من غير امتداد مطابق (اترفع قبل تصليح الامتداد): Zernio مش هيعرف إنه فيديو، فنرفعه تاني
    if (!empty($r['public_url']) && !((string)$r['mime'] === 'image/webp' && preg_match('~\.webp(\?|$)~i', (string)$r['public_url']) && webp_still(media_file_path($wid, $r))) && !media_temp_old((string)$r['public_url']) && (strpos((string)$r['mime'], 'video/') !== 0 || preg_match('~\.(mp4|mov|webm|m4v|mpeg|avi)(\?|$)~i', (string)$r['public_url']))) { if ($ctx !== '') media_log_use($wid, $id, $ctx, $ref); return (string)$r['public_url']; }
    $u = $z->uploadFile(media_file_path($wid, $r), (string)$r['name'], (string)$r['mime']);
    db()->prepare('UPDATE media_files SET public_url = ? WHERE id = ?')->execute([$u, $id]);
    if ($ctx !== '') media_log_use($wid, $id, $ctx, $ref); // بعد النجاح فقط
    return $u;
}

/** حذف مؤقت (للسلة) - بيترجع بـ media_restore، وبيتمسح نهائي بعد 30 يوم */
function media_trash(int $wid, array $ids): int
{
    $n = 0; $dirs = [];
    foreach (media_chunks($ids) as $c) { $in = media_in($c); $a = array_merge([$wid], $c);
        $st = db()->prepare("SELECT DISTINCT folder FROM media_files WHERE workspace_id = ? AND id IN ($in) AND deleted_at IS NULL"); $st->execute($a); $d = $st->fetchAll(PDO::FETCH_COLUMN);
        $st = db()->prepare("UPDATE media_files SET deleted_at = NOW() WHERE workspace_id = ? AND id IN ($in) AND deleted_at IS NULL"); $st->execute($a); if ($st->rowCount()) { $n += $st->rowCount(); $dirs = array_merge($dirs, $d); } }
    media_folders_keep($wid, $dirs); return $n; // المجلد لا يختفي لأن آخر ملف فيه حُذف
}
function media_chunks(array $ids): array { return array_chunk(array_values(array_unique(array_filter(array_map('intval', $ids)))), 500); }
/** من هذه الملفات: ما يحمل اسمًا موجودًا في المجلد المقصود (أو مكررًا بينها). هذه وحدها تحتاج اسمًا جديدًا */
function media_clash(int $wid, array $c, ?string $folder): array
{
    $in = media_in($c); $f = $folder === null ? 'm.folder' : '?'; $a = $folder === null ? [] : [$folder];
    $st = db()->prepare("SELECT m.id, m.folder, m.name FROM media_files m WHERE m.workspace_id = ? AND m.id IN ($in) AND (EXISTS (SELECT 1 FROM media_files o WHERE o.workspace_id = m.workspace_id AND o.deleted_at IS NULL AND o.name = m.name AND o.folder = $f AND o.id <> m.id)
        OR EXISTS (SELECT 1 FROM media_files b WHERE b.workspace_id = m.workspace_id AND b.id IN ($in) AND b.id < m.id AND b.name = m.name" . ($folder === null ? ' AND b.folder = m.folder' : '') . ')) ORDER BY m.id');
    $st->execute(array_merge([$wid], $c, $a, $c)); return $st->fetchAll();
}
function media_restore(int $wid, array $ids): int
{
    $n = 0;
    foreach (media_chunks($ids) as $c) {
        $st = db()->prepare('SELECT id FROM media_files WHERE workspace_id = ? AND id IN (' . media_in($c) . ') AND deleted_at IS NOT NULL'); $st->execute(array_merge([$wid], $c)); $c = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)); if (!$c) continue;
        $bad = media_clash($wid, $c, null); $ok = array_values(array_diff($c, array_map('intval', array_column($bad, 'id'))));
        if ($ok) { $st = db()->prepare('UPDATE media_files SET deleted_at = NULL WHERE workspace_id = ? AND id IN (' . media_in($ok) . ') AND deleted_at IS NOT NULL'); $st->execute(array_merge([$wid], $ok)); $n += $st->rowCount(); }
        $st = db()->prepare('UPDATE media_files SET deleted_at = NULL, name = ? WHERE workspace_id = ? AND id = ? AND deleted_at IS NOT NULL');
        foreach ($bad as $r) { $st->execute([media_free_name($wid, (string)$r['folder'], (string)$r['name'], (int)$r['id']), $wid, (int)$r['id']]); $n += $st->rowCount(); }
    }
    return $n;
}
/** نقل إلى مجلد، والاسم المكرر هناك يأخذ رقمًا بدل ملفين بالاسم نفسه. $was: الأسماء السابقة لما تغيّر اسمه، ليعود مع «تراجع» */
function media_move(int $wid, array $ids, string $folder, array &$was = []): int
{
    $n = 0; $dirs = [$folder];
    foreach (media_chunks($ids) as $c) {
        $st = db()->prepare('SELECT id, folder FROM media_files WHERE workspace_id = ? AND id IN (' . media_in($c) . ') AND deleted_at IS NULL'); $st->execute(array_merge([$wid], $c)); $go = [];
        foreach ($st->fetchAll() as $r) { $n++; if ((string)$r['folder'] === $folder) continue; $dirs[] = (string)$r['folder']; $go[] = (int)$r['id']; } if (!$go) continue;
        $bad = media_clash($wid, $go, $folder); $ok = array_values(array_diff($go, array_map('intval', array_column($bad, 'id'))));
        if ($ok) db()->prepare('UPDATE media_files SET folder = ? WHERE workspace_id = ? AND id IN (' . media_in($ok) . ') AND deleted_at IS NULL')->execute(array_merge([$folder, $wid], $ok));
        $st = db()->prepare('UPDATE media_files SET folder = ?, name = ? WHERE workspace_id = ? AND id = ? AND deleted_at IS NULL');
        foreach ($bad as $r) { $nn = media_free_name($wid, $folder, (string)$r['name'], (int)$r['id']); $st->execute([$folder, $nn, $wid, (int)$r['id']]); if ($nn !== (string)$r['name']) $was[(int)$r['id']] = (string)$r['name']; }
    }
    if ($n) media_folders_keep($wid, $dirs); return $n;
}
/** مسح نهائي لما مضى على نقله إلى السلة 30 يومًا: من المهمة الدورية، وعند فتح صفحة الوسائط. يعيد عدد ما مُسح */
function media_purge_old(int $wid): int
{
    $old = 'deleted_at < (NOW() - INTERVAL 30 DAY)';
    $st = db()->prepare("SELECT id FROM media_files WHERE workspace_id = ? AND deleted_at IS NOT NULL AND $old ORDER BY id LIMIT 100"); $st->execute([$wid]);
    return media_purge($wid, $st->fetchAll(PDO::FETCH_COLUMN), $old);
}
/** حذف نهائي لما في السلة من هذه الملفات. الشرط يُفحص لحظة الحذف مع قفل الصفوف، فلا يُمسح ملف استُرجع للتو */
function media_purge(int $wid, array $ids, string $if = '1 = 1'): int
{
    $n = 0; $pdo = db();
    foreach (media_chunks($ids) as $c) { $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT * FROM media_files WHERE workspace_id = ? AND id IN (' . media_in($c) . ") AND deleted_at IS NOT NULL AND $if FOR UPDATE"); $st->execute(array_merge([$wid], $c)); $rs = $st->fetchAll();
            if ($rs) { $d = array_map('intval', array_column($rs, 'id')); $pdo->prepare('DELETE FROM media_files WHERE workspace_id = ? AND id IN (' . media_in($d) . ')')->execute(array_merge([$wid], $d)); }
            if ($own) $pdo->commit();
        } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        if (!$rs) continue; $n += count($rs);
        try { $pdo->prepare('DELETE FROM media_usage WHERE workspace_id = ? AND file_id IN (' . media_in($d) . ')')->execute(array_merge([$wid], $d)); } catch (Throwable $e) {}
        mdx_forget($wid, $d);
        foreach ($rs as $r) media_unlink($wid, $r);
    }
    return $n;
}
/** الملف ومصغراته من القرص */
function media_unlink(int $wid, array $r): void
{
    $p = media_file_path($wid, $r); if (is_file($p) && !@unlink($p)) error_log('media: file left on disk ' . basename($p));
    foreach (['.jpg', 'b.jpg', 'b.png', 'b.webp', 'c.jpg', 'c.png', 'c.webp', 'v.jpg', 'm.jpg', 'm.png', 'm.webp', 'w.jpg'] as $sx) { $t = media_dir($wid) . '/thumbs/' . (int)$r['id'] . $sx; if (is_file($t)) @unlink($t); }
}

function media_fmt_size(int $b): string
{
    return $b >= 1073741824 ? round($b / 1073741824, 1) . ' GB' : ($b >= 1048576 ? round($b / 1048576, 1) . ' MB' : ($b >= 1024 ? round($b / 1024) . ' KB' : ($b > 0 ? $b . ' B' : '0')));
}

/**
 * خانة رفع ملف بتقبل كمان ملف من المكتبة: الـ JS بيبعت lib_{field}=ID.
 * بيرجع شكل $_FILES العادي (tmp_name = مسار الملف في المكتبة، lib = true) أو null.
 */
function media_lib_file(string $field): ?array
{
    $id = (int)($_POST['lib_' . $field] ?? 0); if (!$id) return null;
    $r = media_get((int)ws('id'), $id); if (!$r || !empty($r['deleted_at'])) return null; // ملف في سلة المحذوفات
    $p = media_file_path((int)ws('id'), $r); if (!is_file($p)) return null;
    return ['name' => (string)$r['name'], 'type' => (string)$r['mime'], 'tmp_name' => $p, 'error' => UPLOAD_ERR_OK, 'size' => (int)filesize($p), 'lib' => true, 'lib_id' => $id];
}

/** ملف مرفوع بأمان؟ (مرفوع فعلًا أو جاي من المكتبة) */
function media_is_file(?array $f): bool
{
    return $f && ($f['error'] ?? 1) === UPLOAD_ERR_OK && (!empty($f['lib']) ? is_file($f['tmp_name']) : is_uploaded_file((string)$f['tmp_name']));
}

/** نسخة من أي صورة/فيديو اترفع من أي صفحة في المكتبة (فولدر باسم الصفحة) - من غير ما يوقف لو فشل */
function media_capture(string $path, string $name, string $folder): void
{
    try {
        $mime = (string)(mime_content_type($path) ?: '');
        if (!isset(media_types()[$mime]) || !in_array(media_kind($mime), ['image', 'video'], true)) return;
        media_store_path((int)ws('id'), $path, $name, $mime, $folder);
    } catch (Throwable $e) { /* المكتبة اختيارية هنا */ }
}

/* ---------- مستخدم فين ---------- */
function media_log_use(int $wid, int $id, string $ctx, string $ref = ''): void
{
    try { db()->prepare('INSERT INTO media_usage (workspace_id, file_id, ctx, ref) VALUES (?, ?, ?, ?)')->execute([$wid, $id, mb_substr($ctx, 0, 40), mb_substr($ref, 0, 200) ?: null]); } catch (Throwable $e) {}
}
function media_uses(int $wid, int $id): array
{
    $st = db()->prepare('SELECT ctx, ref, used_at FROM media_usage WHERE workspace_id = ? AND file_id = ? ORDER BY used_at DESC LIMIT 30'); $st->execute([$wid, $id]);
    $lab = ['post' => t('منشور'), 'message' => t('رسالة'), 'ad' => t('إعلان'), 'gmb' => 'Google Business', 'builder' => t('منشئ الحملات'), 'link' => t('رابط عام اتنسخ'), 'wa_profile' => t('بروفايل واتساب'), 'mcp_post' => t('منشور')];
    return array_map(function ($r) use ($lab) { return ['what' => $lab[$r['ctx']] ?? $r['ctx'], 'ref' => (string)($r['ref'] ?? ''), 'at' => (string)$r['used_at'], 'ts' => (int)strtotime((string)$r['used_at'])]; }, $st->fetchAll());
}

/** قبل الحذف: كم ملفًا مستخدم من هذه الملفات (وما داخل المجلدات)، وأين */
function media_uses_sum(int $wid, array $ids, array $dirs): array
{
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, 5000); $w = []; $a = [$wid];
    if ($ids) { $w[] = 'f.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'; $a = array_merge($a, $ids); }
    foreach (array_slice($dirs, 0, 50) as $d) { if (!is_string($d) || $d === '') continue; $w[] = '(BINARY f.folder = ? OR BINARY f.folder LIKE ?)'; $a[] = $d; $a[] = addcslashes($d, '%_\\') . '/%'; }
    if (!$w) return ['n' => 0, 'in' => []];
    $st = db()->prepare('SELECT f.id FROM media_files f WHERE f.workspace_id = ? AND (' . implode(' OR ', $w) . ') LIMIT 5000'); $st->execute($a); $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)); if (!$ids) return ['n' => 0, 'in' => []];
    $lab = ['post' => t('منشورات'), 'mcp_post' => t('منشورات'), 'message' => t('رسائل'), 'ad' => t('إعلانات'), 'gmb' => 'Google Business', 'builder' => t('منشئ الحملات'), 'wa_profile' => t('ملف واتساب'), 'plan' => t('خطط المحتوى'), 'design' => t('تصاميم')];
    $f = []; $in = []; $add = function (string $k, int $fid, string $o) use (&$f, &$in, $lab) { $f[$fid][$lab[$k] ?? $k] = 1; $in[$lab[$k] ?? $k][$o] = 1; }; $q = implode(',', array_fill(0, count($ids), '?')); $set = array_flip($ids);
    $st = db()->prepare("SELECT ctx, file_id, COALESCE(ref, '') ref, used_at FROM media_usage WHERE workspace_id = ? AND ctx <> 'link' AND file_id IN ($q)"); $st->execute(array_merge([$wid], $ids)); foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $add((string)$r['ctx'], (int)$r['file_id'], $r['ref'] . '|' . $r['used_at']);
    // عناصر الخطط والتصاميم المحفوظة تشير إلى الملف برقمه. العدد فقط، بلا أسماء قد لا يملك العضو فتحها
    foreach (['plan' => "SELECT id, CONCAT_WS(',', media_id, media_ids, media_raw) x FROM cp_items WHERE workspace_id = ? AND (media_id IS NOT NULL OR media_ids IS NOT NULL OR media_raw IS NOT NULL)", 'design' => "SELECT id, data x FROM designs WHERE workspace_id = ? AND data LIKE '%file=%'"] as $k => $sql) try { $st = db()->prepare($sql); $st->execute([$wid]);
        while ($r = $st->fetch(PDO::FETCH_ASSOC)) if (preg_match_all($k === 'plan' ? '/\d+/' : '/[?&;6]file=(\d+)/', (string)$r['x'], $mm)) foreach (array_unique($mm[$k === 'plan' ? 0 : 1]) as $x) if (isset($set[(int)$x])) $add($k, (int)$x, (string)$r['id']); } catch (Throwable $e) { error_log('media uses: ' . $e->getMessage()); }
    $o = []; foreach ($in as $l => $c) $o[] = $l . ': ' . count($c); return ['n' => count($f), 'in' => $o, 'by' => $f];
}

/* ---------- مشاركة فولدر برابط ---------- */
function media_share_create(int $wid, string $folder, int $days, bool $download): array
{
    $tok = bin2hex(random_bytes(20));
    db()->prepare('INSERT INTO media_shares (workspace_id, token, folder, expires_at, allow_download, created_by) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$wid, $tok, $folder, $days > 0 ? date('Y-m-d H:i:s', time() + $days * 86400) : null, $download ? 1 : 0, (int)(current_user()['id'] ?? 0) ?: null]);
    return ['token' => $tok, 'url' => media_share_url($tok)];
}
/** رابط لملفات محددة (حتى 20) من رسالة بريد. اسم المجلد لا يمكن أن يوجد، فلا يفتح الرابط غير ملفاته في أي مسار قديم */
const MEDIA_SHARE_FILES = "\u{1}files";
function media_share_files(int $wid, array $ids, int $days): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); if (!$ids || count($ids) > 20) throw new RuntimeException(t('اختر من ملف واحد إلى 20 ملفًا.'));
    $f = []; foreach ($ids as $i) { $r = media_get($wid, $i); if (!$r || !empty($r['deleted_at'])) throw new RuntimeException(t('الملف مش موجود')); $f[] = $r; }
    $x = media_share_create($wid, MEDIA_SHARE_FILES, $days, true); db()->prepare('UPDATE media_shares SET files = ? WHERE token = ? AND workspace_id = ?')->execute([implode(',', $ids), $x['token'], $wid]);
    return $x + ['n' => count($f), 'name' => (string)$f[0]['name'], 'size' => media_fmt_size((int)array_sum(array_column($f, 'size')))];
}
function media_share_url(string $tok): string { return clean_url(rtrim(base_url(), '/') . '/' . url('share', ['t' => $tok])); }
function media_shares(int $wid, string $folder): array
{
    $st = db()->prepare('SELECT id, workspace_id, created_by, token, expires_at, allow_download, views, created_at FROM media_shares WHERE workspace_id = ? AND BINARY folder = ? ORDER BY id DESC'); $st->execute([$wid, $folder]); $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    // روابط ملفات البريد تظهر مع المجلد الذي فيه الملف، ومع المكتبة كلها، حتى يمكن إيقافها
    $q = db()->prepare('SELECT id, workspace_id, created_by, token, expires_at, allow_download, views, created_at, files FROM media_shares WHERE workspace_id = ? AND BINARY folder = ? AND (expires_at IS NULL OR expires_at > ?) ORDER BY id DESC LIMIT 200'); $q->execute([$wid, MEDIA_SHARE_FILES, date('Y-m-d H:i:s')]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $nm = []; $in = false; foreach (array_filter(explode(',', (string)$r['files'])) as $i) { $f = media_get($wid, (int)$i); if (!$f || !empty($f['deleted_at'])) continue; $nm[] = (string)$f['name']; if ($folder === '' || (string)$f['folder'] === $folder || strpos((string)$f['folder'], $folder . '/') === 0) $in = true; } if ($in) $rows[] = $r + ['names' => $nm]; }
    return array_map(function ($r) { return ['id' => (int)$r['id'], 'names' => $r['names'] ?? [], 'url' => media_share_url($r['token']), 'exp' => $r['expires_at'], 'expTs' => $r['expires_at'] ? (int)strtotime((string)$r['expires_at']) : 0, 'expired' => ($r['expires_at'] && strtotime($r['expires_at']) < time()) || !media_share_alive($r), 'mine' => media_boss() || (int)$r['created_by'] === (int)mdx_uid(), 'dl' => (bool)$r['allow_download'], 'views' => (int)$r['views'], 'at' => $r['created_at']]; }, $rows);
}
/** مشاركة صالحة من التوكن أو null */
function media_share_get(string $tok): ?array
{
    if (!preg_match('/^[a-f0-9]{40}$/', $tok)) return null;
    $st = db()->prepare('SELECT * FROM media_shares WHERE token = ?'); $st->execute([$tok]); $r = $st->fetch();
    if (!$r || ($r['expires_at'] && strtotime($r['expires_at']) < time()) || !media_share_alive($r)) return null;
    return $r;
}

/* ---------- الذكاء الاصطناعي: اسم ووسوم ووصف من محتوى الصورة ---------- */
/** اسم ملف شكله عشوائي (كاميرا/واتساب/سكرين شوت/رقم) يستاهل اسم أوضح */
function media_name_is_generic(string $n): bool
{
    $b = mb_strtolower(preg_replace('/\.[^.]+$/', '', $n));
    return (bool)preg_match('/^(img|image|dsc|dcim|pxl|photo|screenshot|screen shot|whatsapp|wa|snapchat|ai-|unnamed|download|untitled|file|scan|mvimg|vid|video|\d|[a-f0-9]{8,})|^\S{1,3}$|\d{6,}/u', $b);
}
function media_ai_tag(int $wid, int $id, bool $rename): array
{
    $r = media_get($wid, $id); if (!$r || !empty($r['deleted_at'])) throw new RuntimeException(t('الملف مش موجود'));
    if (media_kind((string)$r['mime']) !== 'image') throw new RuntimeException(t('الذكاء الاصطناعي بيقرا الصور بس'));
    $p = media_thumb_path($wid, $r); if (!is_file($p) || filesize($p) > 4 * 1048576) throw new RuntimeException(t('الصورة كبيرة جدًا للقراءة'));
    $mime = media_thumb_mime($p, $r);
    $res = ai_chat([
        ['role' => 'system', 'content' => 'You label images for a marketing team\'s media library. Look at the image and return ONLY JSON: {"name":"short descriptive file name in ' . (lang() === 'en' ? 'English' : 'Arabic') . ' (2-5 words, no extension)","tags":["5 to 8 short tags: mix Arabic and English, e.g. منتج, product, شعار, logo, خلفية بيضاء, people, outdoor, text overlay"],"desc":"one ' . (lang() === 'en' ? 'English' : 'Arabic') . ' sentence describing what is in the image and whether it suits an ad (e.g. clear product photo on white background)"}. Never invent brand names you cannot read in the image.'],
        ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'File: ' . $r['name']], ['type' => 'image_url', 'image_url' => ['url' => 'data:' . $mime . ';base64,' . base64_encode((string)file_get_contents($p))]]]],
    ], 300, 'media_tag');
    $txt = (string)$res['text']; if (preg_match('/\{.*\}/s', $txt, $m)) $txt = $m[0];
    $j = json_decode($txt, true); if (!is_array($j)) throw new RuntimeException(t('الرد مكانش بالشكل المتوقع، جرّب تاني.'));
    $old = array_filter(array_map('trim', explode(',', (string)$r['tags'])), 'strlen');
    $new = array_slice(array_filter(array_map(function ($x) { return mb_substr(trim((string)$x), 0, 40); }, (array)($j['tags'] ?? [])), 'strlen'), 0, 8);
    $tags = implode(', ', array_slice(array_values(array_unique(array_merge($old, $new))), 0, 16));
    $name = (string)$r['name'];
    if ($rename && !empty($j['name']) && media_name_is_generic($name)) {
        $ext = pathinfo($name, PATHINFO_EXTENSION); $nn = trim(preg_replace('/[\x00-\x1f\/\\\\.]+/u', ' ', (string)$j['name'])); if ($nn !== '') $name = media_free_name($wid, (string)$r['folder'], mb_substr($nn, 0, 200) . ($ext ? '.' . $ext : ''), $id);
    }
    db()->prepare('UPDATE media_files SET tags = ?, ai_desc = ?, ai_at = NOW(), name = ? WHERE workspace_id = ? AND id = ?')->execute([mb_substr($tags, 0, 500), mb_substr(trim((string)($j['desc'] ?? '')), 0, 500) ?: null, $name, $wid, $id]);
    return media_row(media_get($wid, $id));
}


/**
 * قائمة مكان واحد في المكتبة (بالصفحات، الترتيب والفلترة على السيرفر) - للسرعة مع آلاف الملفات.
 * loc: all (جذر المكتبة، أو كل الملفات لو فيه بحث) | every (كل الملفات في كل المجلدات) | folder | recent | star | image | video | audio | doc | trash
 * $after: آخر ملف ظاهر، والصفحة التالية تبدأ بعده مباشرة (لا يتكرر ملف ولا يسقط لو تغيرت المكتبة أثناء التمرير)
 */
function media_query(int $wid, string $loc, string $folder, string $q, string $sort, int $dir, int $offset, int $limit, int $after = 0, int $by = 0, array $x = []): array
{
    [$where, $a, $col, $dir] = media_where($wid, $loc, $folder, $q, $sort, $dir, $by, $x);
    $st = db()->prepare("SELECT COUNT(*) FROM media_files WHERE $where"); $st->execute($a); $total = (int)$st->fetchColumn();
    if ($after && ($c = media_get($wid, $after)) && $c[$col] !== null) { $op = $dir > 0 ? '>' : '<'; $where .= " AND ($col $op ? OR ($col = ? AND id $op ?))"; array_push($a, $c[$col], $c[$col], $after); $offset = 0; }
    $st = db()->prepare("SELECT * FROM media_files WHERE $where ORDER BY $col " . ($dir > 0 ? 'ASC' : 'DESC') . ", id " . ($dir > 0 ? 'ASC' : 'DESC') . " LIMIT " . max(1, min(500, $limit)) . " OFFSET " . max(0, $offset));
    $st->execute($a); $rs = $st->fetchAll(); $o = array_map('media_row', $rs);
    if ($loc === 'dup' && $o) { $by = media_uses_sum($wid, array_column($o, 'id'), [])['by'] ?? []; foreach ($o as $i => $x) $o[$i] += ['dup' => substr((string)$rs[$i]['sha1'], 0, 12), 'in' => array_keys($by[(int)$x['id']] ?? [])]; }
    return [$o, $total];
}

function media_where(int $wid, string $loc, string $folder, string $q, string $sort, int $dir, int $by = 0, array $x = []): array
{
    $w = ['workspace_id = ?', $loc === 'trash' ? 'deleted_at IS NOT NULL' : 'deleted_at IS NULL']; $a = [$wid];
    if ($loc === 'folder') {
        if ($q !== '' || $x) { $w[] = '(folder = ? OR folder LIKE ?)'; array_push($a, $folder, addcslashes($folder, '%_\\') . '/%'); } else { $w[] = 'folder = ?'; $a[] = $folder; }
    } elseif ($loc === 'all' && $q === '' && !$x) { $w[] = "folder = ''"; }
    elseif ($loc === 'recent') $w[] = 'created_at > (NOW() - INTERVAL 7 DAY)';
    elseif ($loc === 'star') $w[] = 'starred = 1';
    elseif ($loc === 'dup') { $w[] = 'sha1 IN (SELECT sha1 FROM (SELECT sha1 FROM media_files WHERE workspace_id = ? AND deleted_at IS NULL AND sha1 IS NOT NULL GROUP BY sha1 HAVING COUNT(*) > 1) d)'; $a[] = $wid; }
    elseif (in_array($loc, ['image', 'video', 'audio'], true)) { $w[] = 'mime LIKE ?'; $a[] = $loc . '/%'; }
    elseif ($loc === 'doc') $w[] = "mime NOT LIKE 'image/%' AND mime NOT LIKE 'video/%' AND mime NOT LIKE 'audio/%'";
    if ($by > 0) { $w[] = 'uploaded_by = ?'; $a[] = $by; }
    if ($q !== '') media_q($q, $w, $a);
    if ($x) mdx_where($wid, $x, $w, $a);
    $col = ['name' => 'name', 'size' => 'size', 'type' => 'mime', 'date' => $loc === 'trash' ? 'deleted_at' : 'created_at'][$sort] ?? 'created_at';
    if ($loc === 'dup') { $col = 'sha1'; $dir = 1; } // النسخ المتطابقة متجاورة، والأقدم أولًا
    return [implode(' AND ', $w), $a, $col, $dir];
}
/** «تحديد كل النتائج»: أرقام الملفات وحجمها بلا تحميل الملفات نفسها */
function media_query_ids(int $wid, string $loc, string $folder, string $q, string $sort, int $dir, int $by, int $cap, array $x = []): array
{
    [$where, $a, $col, $dir] = media_where($wid, $loc, $folder, $q, $sort, $dir, $by, $x); $d = $dir > 0 ? 'ASC' : 'DESC';
    $st = db()->prepare("SELECT id, size FROM media_files WHERE $where ORDER BY $col $d, id $d LIMIT " . ($cap + 1)); $st->execute($a); $r = $st->fetchAll(PDO::FETCH_NUM); $more = count($r) > $cap; $r = array_slice($r, 0, $cap);
    return ['ids' => array_map('intval', array_column($r, 0)), 'size' => (int)array_sum(array_column($r, 1)), 'more' => $more];
}
/** من رفع ملفات في المكتبة: الرقم => الاسم */
function media_people(int $wid): array
{
    $st = db()->prepare('SELECT u.id, u.name FROM (SELECT DISTINCT uploaded_by FROM media_files WHERE workspace_id = ? AND uploaded_by IS NOT NULL) m JOIN users u ON u.id = m.uploaded_by ORDER BY u.name'); $st->execute([$wid]);
    $o = []; foreach ($st->fetchAll() as $r) $o[(int)$r['id']] = (string)$r['name']; return $o;
}

/** أعداد الوصول السريع في استعلام واحد */
function media_counts(int $wid): array
{
    $st = db()->prepare("SELECT SUM(deleted_at IS NULL) a, SUM(deleted_at IS NULL AND created_at > (NOW() - INTERVAL 7 DAY)) r, SUM(deleted_at IS NULL AND starred = 1) s,
        SUM(deleted_at IS NULL AND mime LIKE 'image/%') i, SUM(deleted_at IS NULL AND mime LIKE 'video/%') v, SUM(deleted_at IS NULL AND mime LIKE 'audio/%') u, SUM(deleted_at IS NULL AND mime NOT LIKE 'image/%' AND mime NOT LIKE 'video/%' AND mime NOT LIKE 'audio/%') d, SUM(deleted_at IS NOT NULL) t, COALESCE(SUM(IF(mime LIKE 'image/%', size, 0)), 0) zi, COALESCE(SUM(IF(mime LIKE 'video/%', size, 0)), 0) zv, COALESCE(SUM(IF(mime LIKE 'audio/%', size, 0)), 0) za, COALESCE(SUM(size), 0) sz, COALESCE(SUM(IF(deleted_at IS NOT NULL, size, 0)), 0) szt
        FROM media_files WHERE workspace_id = ?");
    $st->execute([$wid]); $r = $st->fetch() ?: [];
    $st = db()->prepare('SELECT COALESCE(SUM(n), 0) FROM (SELECT COUNT(*) n FROM media_files WHERE workspace_id = ? AND deleted_at IS NULL AND sha1 IS NOT NULL GROUP BY sha1 HAVING n > 1) d'); $st->execute([$wid]); $dup = (int)$st->fetchColumn();
    return ['dup' => $dup, 'all' => (int)($r['a'] ?? 0), 'recent' => (int)($r['r'] ?? 0), 'star' => (int)($r['s'] ?? 0), 'image' => (int)($r['i'] ?? 0), 'video' => (int)($r['v'] ?? 0), 'audio' => (int)($r['u'] ?? 0), 'doc' => (int)($r['d'] ?? 0), 'trash' => (int)($r['t'] ?? 0), 'size' => (int)($r['sz'] ?? 0), 'sizeTrash' => (int)($r['szt'] ?? 0),
        'by' => ['image' => (int)($r['zi'] ?? 0), 'video' => (int)($r['zv'] ?? 0), 'audio' => (int)($r['za'] ?? 0), 'doc' => (int)(($r['sz'] ?? 0) - ($r['zi'] ?? 0) - ($r['zv'] ?? 0) - ($r['za'] ?? 0))]];
}

/** حذف مجلد: ملفاته ومجلداته تنتقل إلى المجلد الذي فوقه. يحفظ ما يلزم لإعادته كما كان، ويعيد [المجلد الأعلى، عدد الروابط المغلقة، رقم التراجع] */
function media_folder_drop(int $wid, string $old): array
{
    $parent = strpos($old, '/') !== false ? substr($old, 0, strrpos($old, '/')) : ''; $pre = $parent === '' ? '' : $parent . '/'; $like = addcslashes($old, '%_\\') . '/%';
    $un = ['old' => $old, 'files' => [], 'names' => [], 'shares' => [], 'moved' => [], 'keep' => array_values(array_filter(array_map('strval', array_keys(media_folders($wid))), function ($f) use ($old) { return $f === $old || strpos($f, $old . '/') === 0; }))];
    $have = array_flip(array_map('strval', array_keys(media_folders($wid)))); $un['had'] = array_values(array_filter(array_map(function ($f) use ($old, $pre) { return $f === $old ? '' : $pre . substr($f, strlen($old) + 1); }, $un['keep']), function ($f) use ($have) { return isset($have[$f]); })); // كانت موجودة قبل الحذف، فلا تُزال مع التراجع
    $pdo = db(); $pdo->beginTransaction();
    try {
        $fq = $pdo->prepare('SELECT id, folder FROM media_files WHERE workspace_id = ? AND (BINARY folder = ? OR BINARY folder LIKE ?) FOR UPDATE'); $fq->execute([$wid, $old, $like]); foreach ($fq->fetchAll(PDO::FETCH_NUM) as $r) $un['files'][(string)$r[1]][] = (int)$r[0];
        $sq = $pdo->prepare('SELECT * FROM media_shares WHERE workspace_id = ? AND (BINARY folder = ? OR BINARY folder LIKE ?)'); $sq->execute([$wid, $old, $like]);
        foreach ($sq->fetchAll(PDO::FETCH_ASSOC) as $shr) { $to = (string)$shr['folder'] === $old ? null : $pre . substr((string)$shr['folder'], strlen($old) + 1); // لو المكان الجديد فيه مجلد بنفس الاسم: الرابط يتلغى حتى لا يكشف ملفات لم تُشارك
            if ($to === null || media_folder_exists($wid, $to)) { $pdo->prepare('DELETE FROM media_shares WHERE id = ?')->execute([(int)$shr['id']]); $un['shares'][] = $shr; }
            else { $pdo->prepare('UPDATE media_shares SET folder = ? WHERE id = ?')->execute([$to, (int)$shr['id']]); $un['moved'][(int)$shr['id']] = (string)$shr['folder']; } }
        $fq = $pdo->prepare('SELECT id FROM media_files WHERE workspace_id = ? AND BINARY folder = ? AND deleted_at IS NULL'); $fq->execute([$wid, $old]);
        foreach (media_chunks($fq->fetchAll(PDO::FETCH_COLUMN)) as $c) foreach (media_clash($wid, $c, $parent) as $r) { $nn = media_free_name($wid, $parent, (string)$r['name'], (int)$r['id']); $pdo->prepare('UPDATE media_files SET folder = ?, name = ? WHERE id = ?')->execute([$parent, $nn, (int)$r['id']]); $un['names'][(int)$r['id']] = [(string)$r['name'], $nn]; }
        $pdo->prepare('UPDATE media_files SET folder = CASE WHEN BINARY folder = ? THEN ? ELSE CONCAT(?, SUBSTRING(folder, ?)) END WHERE workspace_id = ? AND (BINARY folder = ? OR BINARY folder LIKE ?)')->execute([$old, $parent, $pre, mb_strlen($old) + 2, $wid, $old, $like]);
        media_folders_edit($wid, function (array $k) use ($old, $pre, $parent) { $o = [$parent]; foreach ($k as $f) { if ($f === $old) continue; $o[] = strpos($f, $old . '/') === 0 ? $pre . substr($f, strlen($old) + 1) : $f; } return $o; });
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    $tok = bin2hex(random_bytes(12)); mi_cache_put('md_undo_' . $wid . '_' . $tok, $un); return [$parent, count($un['shares']), $tok];
}
/** تراجع عن حذف مجلد خلال ساعة: ما لم يُنقل بعدها يعود إلى مكانه واسمه، وتعود روابط مشاركته */
function media_folder_undo(int $wid, string $tok): string
{
    $k = 'md_undo_' . $wid . '_' . $tok; $u = preg_match('/^[a-f0-9]{24}$/', $tok) ? mi_cache_get($k, 3600) : null; if (!is_array($u) || empty($u['old'])) throw new RuntimeException(t('انتهت مهلة التراجع.'));
    $old = (string)$u['old']; if (media_folder_exists($wid, $old)) throw new RuntimeException(t('يوجد مجلد بهذا الاسم بالفعل.'));
    $parent = strpos($old, '/') !== false ? substr($old, 0, strrpos($old, '/')) : ''; $pre = $parent === '' ? '' : $parent . '/'; $pdo = db(); $pdo->beginTransaction();
    try {
        foreach ($u['files'] as $f => $ids) { $f = (string)$f; $now = $f === $old ? $parent : $pre . substr($f, strlen($old) + 1); foreach (media_chunks($ids) as $c) $pdo->prepare('UPDATE media_files SET folder = ? WHERE workspace_id = ? AND BINARY folder = ? AND id IN (' . media_in($c) . ')')->execute(array_merge([$f, $wid, $now], $c)); }
        foreach ($u['names'] as $id => $n) $pdo->prepare('UPDATE media_files SET name = ? WHERE workspace_id = ? AND id = ? AND name = ? AND BINARY folder = ?')->execute([$n[0], $wid, (int)$id, $n[1], $old]);
        foreach ($u['moved'] as $id => $f) $pdo->prepare('UPDATE media_shares SET folder = ? WHERE workspace_id = ? AND id = ?')->execute([$f, $wid, (int)$id]);
        foreach ($u['shares'] as $r) { $r['workspace_id'] = $wid; $c = array_values(array_filter(array_keys($r), function ($x) { return preg_match('/^[a-z_]+$/', (string)$x); })); $pdo->prepare('INSERT IGNORE INTO media_shares (' . implode(', ', $c) . ') VALUES (' . media_in($c) . ')')->execute(array_map(function ($x) use ($r) { return $r[$x]; }, $c)); }
        media_folders_edit($wid, function (array $l) use ($u, $old, $pre) { $gone = array_map(function ($f) use ($old, $pre) { return $f === $old ? '' : $pre . substr((string)$f, strlen($old) + 1); }, $u['keep']); return array_merge(array_diff($l, array_diff($gone, $u['had'])), $u['keep']); });
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    try { $pdo->prepare('DELETE FROM mi_cache WHERE k = ?')->execute([$k]); } catch (Throwable $e) {} return $old;
}

/** وسوم مرتبة: بلا فارغ ولا مكرر (مهما اختلفت حالة الأحرف)، والفاصلة العربية كالإنجليزية */
function media_tags_clean(string $s): string
{
    $o = []; foreach (preg_split('/[,،\n]+/u', $s) as $x) { $x = trim((string)preg_replace('/\s+/u', ' ', ltrim(trim($x), '#'))); if ($x !== '' && !isset($o[mb_strtolower($x)])) $o[mb_strtolower($x)] = $x; } return implode(', ', $o);
}

/** نصوص المكتبة التي تُعرض بصيغة العدد أو أُضيفت بعد القائمة الأساسية في الترويسة */
function media_ui(): array
{
    return ['nF' => t('ملف واحد|ملفين|%s ملفات|%s ملفًا|%s ملف'), 'nD' => t('مجلد واحد|مجلدين|%s مجلدات|%s مجلدًا|%s مجلد'), 'nI' => t('عنصر واحد|عنصرين|%s عناصر|%s عنصرًا|%s عنصر'), 'nP' => t('صورة واحدة|صورتين|%s صور|%s صورة|%s صورة'), 'nL' => t('رابط واحد|رابطين|%s روابط|%s رابطًا|%s رابط'), 'and' => t('%1$s و%2$s'),
        'uploaded' => t('تم رفع %s'), 'movedN' => t('تم نقل %s'), 'trashed' => t('نُقل إلى السلة: %s'), 'restored' => t('تمت الاستعادة'), 'selected' => t('تم تحديد %s'), 'purgeQ' => t('سيُحذف نهائيًا: %s. لا يمكن التراجع عن ذلك. هل تريد المتابعة؟'), 'pasteN' => t('لصق %s هنا'), 'cutN' => t('تم قص %s. افتح المجلد المطلوب ثم الصق.'), 'zipN' => t('تحميل %s (ZIP)'), 'moveN' => t('نقل %s إلى'), 'aiDone' => t('تم تنظيم %s'), 'aiFail' => t('تعذّرت قراءة %s'),
        'delMixed' => t('سيُحذف: %s. الملفات داخل المجلد تنتقل إلى المجلد الذي فوقه ولا تُحذف. هل تريد المتابعة؟'), 'delLinks' => t('وسيُغلق %s للمشاركة.'), 'dirGone' => t('حُذف المجلد «%s»، وانتقل ما بداخله إلى المجلد الذي فوقه.'), 'dirsGone' => t('تم حذف %s، وانتقل ما بداخلها إلى المجلد الذي فوقها.'), 'undone' => t('عاد كل شيء إلى مكانه.'),
        'selAllN' => t('تحديد كل النتائج (%s)'), 'selCap' => t('الحد الأقصى للتحديد مرة واحدة %s، وفي هذا المكان أكثر من ذلك.'), 'moreErr' => t('تعذّر تحميل المزيد.'), 'noResQ' => t('لا توجد نتائج للبحث عن «%s»'), 'noBy' => t('لا توجد ملفات لهذا العضو هنا.'), 'clearQ' => t('مسح البحث'), 'allQ' => t('ابحث في كل المكتبة'), 'searchS' => t('بحث'),
        'tagsOk' => t('حُفظت الوسوم'), 'upBy' => t('رفعه'), 'byAll' => t('كل الأعضاء'), 'upDir' => t('رفع مجلد'), 'upDirQ' => t('سيُرفع %s. هل تريد المتابعة؟'), 'upDirE' => t('المجلد فارغ.'), 'bigF' => t('عرض أكبر الملفات'), 'auto' => (object)media_auto_labels()];
}
