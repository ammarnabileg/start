<?php
/** المكتبة كسطح مكتب: قفل الملفات والمجلدات، والنسخ الحقيقي، وخصائص التحديد */

/** ما قُفل في الشركة: f أرقام الملفات، d مسارات المجلدات */
function media_locks(int $wid): array
{
    $j = (array)json_decode((string)setting('media_locks_' . $wid, '{}'), true);
    return ['f' => array_fill_keys(array_map('intval', (array)($j['f'] ?? [])), true), 'd' => array_fill_keys(array_map('strval', (array)($j['d'] ?? [])), true)];
}
/** مجلد تنشئه المنصة وتحفظ فيه: مكانه واسمه ثابتان، وما بداخله حر */
function media_dir_sys(string $f): bool { return strpos($f, '/') === false && isset(media_auto_labels()[$f]); }
/** هذا المجلد أو مجلد فوقه مقفل */
function media_dir_locked(array $d, string $f): bool
{
    foreach (array_keys($d) as $x) { $x = (string)$x; if ($x === $f || strpos($f, $x . '/') === 0) return true; }
    return false;
}
/** يرفض تغيير مكان ملف مقفل أو اسمه أو حذفه، ولو كان واحدًا بين كثير */
function media_guard_files(int $wid, array $ids): void
{
    $l = media_locks($wid); if (!$l['f'] && !$l['d']) return; $n = 0;
    foreach (media_rows($wid, $ids) as $id => $r) if (isset($l['f'][$id]) || ($l['d'] && media_dir_locked($l['d'], (string)$r['folder']))) $n++;
    if ($n) throw new RuntimeException(t('في التحديد عناصر مقفلة (%s). افتح القفل أولًا.', $n));
}
/** يرفض نقل مجلد أو تسميته أو حذفه إن كان مقفلًا، أو من مجلدات المنصة، أو بداخله مقفل */
function media_guard_dir(int $wid, string $f): void
{
    if (media_dir_sys($f)) throw new RuntimeException(t('هذا المجلد تستخدمه المنصة، فمكانه واسمه ثابتان. ما بداخله يُنقل ويُحذف كالمعتاد.'));
    $l = media_locks($wid); if (!$l['f'] && !$l['d']) return;
    if (media_dir_locked($l['d'], $f)) throw new RuntimeException(t('هذا المجلد مقفل. افتح القفل أولًا.'));
    $in = false; foreach (array_keys($l['d']) as $x) if (strpos((string)$x, $f . '/') === 0) $in = true;
    if (!$in && $l['f']) foreach (media_rows($wid, array_keys($l['f'])) as $r) if (empty($r['deleted_at']) && ((string)$r['folder'] === $f || strpos((string)$r['folder'], $f . '/') === 0)) { $in = true; break; }
    if ($in) throw new RuntimeException(t('بداخل هذا المجلد عناصر مقفلة. افتح قفلها أولًا.'));
}
function media_lock_set(int $wid, array $ids, array $dirs, bool $on, string $why = ''): int
{
    $ids = array_keys(array_filter(media_rows($wid, $ids), function ($r) { return empty($r['deleted_at']); }));
    $dirs = array_values(array_filter(array_unique(array_map('strval', $dirs)), function ($d) use ($wid) { return $d !== '' && !media_dir_sys($d) && media_folder_exists($wid, $d); }));
    $over = false;
    setting_json_edit('media_locks_' . $wid, function (array $j) use ($wid, $ids, $dirs, $on, $why, &$over) {
        $f = array_map('intval', (array)($j['f'] ?? [])); $d = array_map('strval', (array)($j['d'] ?? []));
        $f = array_keys(media_rows($wid, $f));
        $nf = $on ? array_values(array_unique(array_merge($f, $ids))) : array_values(array_diff($f, $ids)); $nd = $on ? array_values(array_unique(array_merge($d, $dirs))) : array_values(array_diff($d, $dirs));
        if ($on && (count($nf) > 1000 || count($nd) > 300)) { $over = true; return $j; }
        $w = (array)($j['w'] ?? []); $me = mb_substr(trim((string)(current_user()['name'] ?? '')), 0, 80); foreach (array_merge(array_map(function ($i) { return 'f' . $i; }, $ids), array_map(function ($x) { return 'd' . $x; }, $dirs)) as $k) { unset($w[$k]); if ($on) $w[$k] = [mb_substr(trim($why), 0, 200), $me, time()]; }
        return ['f' => $nf, 'd' => $nd, 'w' => array_intersect_key($w, array_flip(array_merge(array_map(function ($i) { return 'f' . $i; }, $nf), array_map(function ($x) { return 'd' . $x; }, $nd))))];
    });
    if ($over) throw new RuntimeException(t('وصلت إلى الحد الأقصى للعناصر المقفلة. اقفل المجلد كله بدل ملفاته.'));
    return count($ids) + count($dirs);
}

/** نسخ ملفات ومجلدات إلى مجلد. النسخة مستقلة: حذف الأصل لا يمسها. يعيد أرقام الملفات الجديدة والمجلدات الجديدة */
function media_copy(int $wid, array $ids, array $dirs, string $to): array
{
    $max = 500; $all = array_map('strval', array_keys(media_folders($wid))); $job = []; $new = []; $taken = array_flip(array_map('mb_strtolower', $all)); $keep = [];
    foreach (media_rows($wid, array_slice($ids, 0, $max + 1)) as $r) if (empty($r['deleted_at'])) $job[] = [$r, $to];
    foreach (array_values(array_unique($dirs)) as $d) {
        if ($d === '' || !media_folder_exists($wid, $d)) continue;
        if ($to === $d || strpos($to, $d . '/') === 0) throw new RuntimeException(t('لا يمكن نسخ المجلد إلى داخل نفسه.'));
        $sys = media_dir_sys($d) ? media_auto_labels()[$d] : ''; $b = strpos($d, '/') !== false ? substr($d, strrpos($d, '/') + 1) : ($sys !== '' ? $sys : $d); $pre = $to === '' ? '' : $to . '/'; $nm = $pre . $b;
        for ($i = 2; isset($taken[mb_strtolower($nm)]) || media_dir_sys($nm); $i++) $nm = $pre . $b . ' (' . $i . ')';
        $taken[mb_strtolower($nm)] = 1; $new[] = $nm; $keep[] = $nm;
        foreach ($all as $x) if (strpos($x, $d . '/') === 0) $keep[] = $nm . substr($x, strlen($d));
        $st = db()->prepare('SELECT * FROM media_files WHERE workspace_id = ? AND deleted_at IS NULL AND (BINARY folder = ? OR BINARY folder LIKE ?) ORDER BY id LIMIT ' . ($max + 1)); $st->execute([$wid, $d, addcslashes($d, '%_\\') . '/%']);
        foreach ($st->fetchAll() as $r) $job[] = [$r, $nm . substr((string)$r['folder'], strlen($d))];
    }
    if (count($job) > $max) throw new RuntimeException(t('الحد الأقصى للنسخ مرة واحدة %s ملف. حدّد عددًا أقل.', $max));
    foreach ($keep as $k) if (mb_strlen($k) > 120) throw new RuntimeException(t('مسار المجلد طويل. الحد الأقصى 120 حرفًا مع المجلدات التي فوقه.'));
    if (!$job && !$new) throw new RuntimeException(t('الملف لم يعد موجودًا. حدّث الصفحة.'));
    $made = []; $out = []; $pdo = db(); $me = function_exists('current_user') ? ((int)(current_user()['id'] ?? 0) ?: null) : null; $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('INSERT INTO media_files (workspace_id, folder, name, mime, size, width, height, path, tags, uploaded_by, sha1, ai_desc, ai_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($job as [$r, $f]) {
            $src = media_file_path($wid, $r); if (!is_file($src)) throw new RuntimeException(t('تعذّر نسخ «%s»: ملفه غير موجود على الخادم.', (string)$r['name']));
            $e = pathinfo((string)$r['path'], PATHINFO_EXTENSION); $fn = date('Ymd') . '_' . bin2hex(random_bytes(8)) . ($e !== '' ? '.' . $e : ''); $dst = media_dir($wid) . '/' . $fn;
            if (!@link($src, $dst) && !@copy($src, $dst)) throw new RuntimeException(t('ما قدرناش نحفظ الملف على السيرفر.'));
            $made[] = $dst;
            $st->execute([$wid, $f, media_free_name($wid, $f, (string)$r['name']), $r['mime'], $r['size'], $r['width'], $r['height'], $fn, $r['tags'], $me, $r['sha1'], $r['ai_desc'], $r['ai_at']]); $nid = (int)$pdo->lastInsertId(); $out[] = $nid;
            $vt = media_dir($wid) . '/thumbs/' . (int)$r['id'] . 'v.jpg'; if (is_file($vt) && @copy($vt, $n = media_dir($wid) . '/thumbs/' . $nid . 'v.jpg')) $made[] = $n;
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); foreach ($made as $p) @unlink($p); throw $e; }
    media_folders_keep($wid, array_merge([$to], $keep));
    return ['ids' => $out, 'dirs' => $new];
}

/** خصائص التحديد: عدد الملفات والمجلدات والحجم، ومنها ما بداخل المجلدات */
function media_props(int $wid, array $ids, array $dirs): array
{
    $n = 0; $b = 0; $sub = 0; $kinds = []; $seen = []; $a0 = null; $a1 = null;
    $add = function (array $r) use (&$n, &$b, &$kinds, &$seen, &$a0, &$a1) { if (isset($seen[(int)$r['id']]) || !empty($r['deleted_at'])) return; $seen[(int)$r['id']] = 1; $n++; $b += (int)$r['size']; $k = media_kind((string)$r['mime']); $kinds[$k] = ($kinds[$k] ?? 0) + 1; $t = (int)strtotime((string)$r['created_at']); $a0 = $a0 === null ? $t : min($a0, $t); $a1 = $a1 === null ? $t : max($a1, $t); };
    foreach (media_rows($wid, array_slice($ids, 0, 5000)) as $r) $add($r);
    foreach (array_slice($dirs, 0, 100) as $d) { $d = (string)$d; foreach (array_keys(media_folders($wid)) as $x) if (strpos((string)$x, $d . '/') === 0) $sub++;
        $st = db()->prepare('SELECT id, size, mime, created_at, deleted_at FROM media_files WHERE workspace_id = ? AND deleted_at IS NULL AND (BINARY folder = ? OR BINARY folder LIKE ?)'); $st->execute([$wid, $d, addcslashes($d, '%_\\') . '/%']); while ($r = $st->fetch()) $add($r); }
    return ['n' => $n, 'size' => $b, 'sub' => $sub, 'kinds' => (object)$kinds, 'from' => $a0, 'to' => $a1];
}

function media_desk_ui(): array
{
    return ['copy' => t('نسخ'), 'dupl' => t('تكرار'), 'copiedN' => t('تم نسخ %s. افتح المجلد المطلوب ثم الصق.'), 'pastedN' => t('أُضيفت نسخة من %s'), 'lock' => t('قفل في مكانه'), 'unlock' => t('فتح القفل'), 'lockedT' => t('مقفل: لا يُنقل ولا يُعاد تسميته ولا يُحذف'), 'sysT' => t('مجلد تستخدمه المنصة: مكانه واسمه ثابتان'), 'lockOk' => t('قُفل في مكانه: %s'), 'unlockOk' => t('فُتح القفل: %s'),
        'lockSkip' => t('عناصر مقفلة بقيت كما هي: %s'), 'lockAll' => t('العنصر مقفل في مكانه. افتح القفل أولًا.'), 'props' => t('خصائص'), 'newTab' => t('فتح في تبويب جديد'), 'sortBy' => t('ترتيب حسب'), 'viewAs' => t('طريقة العرض'), 'asc' => t('تصاعدي'), 'desc' => t('تنازلي'), 'imgOps' => t('تعديل الصورة'), 'pasteIn' => t('لصق داخل المجلد'), 'undoK' => t('تراجع عن آخر عملية'), 'noUndo' => t('لا توجد عملية يمكن التراجع عنها.'),
        'renamed' => t('تم تغيير الاسم'), 'copyName' => t('نسخ الاسم'), 'nameOk' => t('نُسخ الاسم'), 'contains' => t('يحتوي'), 'state' => t('الحالة'), 'free0' => t('غير مقفل'), 'stLock' => t('مقفل'), 'range' => t('الفترة'), 'dragCopy' => t('Ctrl مع السحب'), 'copyD' => t('نسخ بدل النقل')];
}
