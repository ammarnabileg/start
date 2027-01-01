<?php
/** المكتبة: إصدارات الملف، والتسميات والحالة والملاحظات وحقوق الاستخدام، والتصفية، والمجلدات الذكية، وسجل الملف، وتقرير المساحة */

const MDX_VERS = 10;

/** أعمدة المكتبة وجداولها، مرة واحدة ومع قفل */
function mdx_db(): void
{
    static $ok = false; if ($ok || setting('media_db_v1', '') === '1') { $ok = true; return; }
    $pdo = db(); $pdo->query("SELECT GET_LOCK('media_db', 20)")->fetchColumn();
    try {
        $have = array_flip($pdo->query('SHOW COLUMNS FROM media_files')->fetchAll(PDO::FETCH_COLUMN));
        foreach (['label' => 'TINYINT UNSIGNED NOT NULL DEFAULT 0', 'state' => "VARCHAR(8) NOT NULL DEFAULT ''", 'note' => 'VARCHAR(1000) NULL', 'rights_until' => 'DATE NULL', 'rev' => 'INT UNSIGNED NOT NULL DEFAULT 0'] as $c => $d) if (!isset($have[$c])) $pdo->exec("ALTER TABLE media_files ADD COLUMN $c $d");
        $pdo->exec('CREATE TABLE IF NOT EXISTS media_versions (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, file_id INT UNSIGNED NOT NULL, name VARCHAR(255) NOT NULL, mime VARCHAR(100) NOT NULL, size INT UNSIGNED NOT NULL, width INT UNSIGNED NULL, height INT UNSIGNED NULL, path VARCHAR(255) NOT NULL, sha1 CHAR(40) NULL, user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY f (workspace_id, file_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $pdo->exec('CREATE TABLE IF NOT EXISTS media_events (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, file_id INT UNSIGNED NOT NULL, act VARCHAR(20) NOT NULL, info VARCHAR(400) NULL, user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY f (workspace_id, file_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        save_setting('media_db_v1', '1'); $ok = true;
    } finally { $pdo->query("SELECT RELEASE_LOCK('media_db')")->fetchColumn(); }
}
function mdx_uid(): ?int { return function_exists('current_user') ? ((int)(current_user()['id'] ?? 0) ?: null) : null; }

/* ---------- سجل الملف ---------- */
function mdx_log(int $wid, array $ids, string $act, string $info = ''): void
{
    try { $u = mdx_uid();
        foreach (media_chunks($ids) as $c) { $a = []; foreach ($c as $i) array_push($a, $wid, $i, $act, mb_substr($info, 0, 400), $u); db()->prepare('INSERT INTO media_events (workspace_id, file_id, act, info, user_id) VALUES ' . implode(',', array_fill(0, count($c), '(?,?,?,?,?)')))->execute($a); }
    } catch (Throwable $e) { error_log('media log: ' . $e->getMessage()); }
}
function mdx_history(int $wid, array $r): array
{
    $l = ['rename' => t('تغيير الاسم'), 'move' => t('نقل'), 'tags' => t('تعديل الوسوم'), 'trash' => t('نقل إلى السلة'), 'restore' => t('استعادة من السلة'), 'copy' => t('إنشاء نسخة'), 'lock' => t('قفل'), 'unlock' => t('فتح القفل'), 'replace' => t('استبدال المحتوى'), 'back' => t('استعادة إصدار سابق'), 'small' => t('ضغط أو تحويل'), 'label' => t('تغيير اللون'), 'state' => t('تغيير الحالة'), 'note' => t('تعديل الملاحظة'), 'rights' => t('تغيير مدة الحقوق')];
    $q = db()->prepare('SELECT e.act, e.info, e.created_at, u.name FROM media_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.workspace_id = ? AND e.file_id = ? ORDER BY e.id DESC LIMIT 40'); $q->execute([$wid, (int)$r['id']]); $o = [];
    foreach ($q->fetchAll() as $x) { $i = (string)$x['info']; if ($x['act'] === 'label') $i = mdx_labels()[(int)$i] ?? ''; if ($x['act'] === 'state') $i = mdx_states()[$i] ?? t('بلا حالة'); if ($x['act'] === 'rights' && $i === '') $i = t('بلا تاريخ'); $o[] = ['what' => $l[$x['act']] ?? $x['act'], 'info' => $i, 'by' => (string)$x['name'], 'ts' => (int)strtotime((string)$x['created_at'])]; }
    $u = ''; if (!empty($r['uploaded_by'])) { $q = db()->prepare('SELECT name FROM users WHERE id = ?'); $q->execute([(int)$r['uploaded_by']]); $u = (string)$q->fetchColumn(); }
    $o[] = ['what' => t('إضافة إلى المكتبة'), 'info' => '', 'by' => $u, 'ts' => (int)strtotime((string)$r['created_at'])]; return $o;
}

/* ---------- الإصدارات ---------- */
function mdx_versions(int $wid, int $id): array
{
    $q = db()->prepare('SELECT v.*, u.name by_name FROM media_versions v LEFT JOIN users u ON u.id = v.user_id WHERE v.workspace_id = ? AND v.file_id = ? ORDER BY v.id DESC'); $q->execute([$wid, $id]);
    return array_map(function ($v) use ($id) { return ['id' => (int)$v['id'], 'name' => (string)$v['name'], 'kind' => media_kind((string)$v['mime']), 'size' => (int)$v['size'], 'w' => (int)$v['width'], 'h' => (int)$v['height'], 'by' => (string)$v['by_name'], 'ts' => (int)strtotime((string)$v['created_at']), 'url' => url('media', ['file' => $id, 'ver' => (int)$v['id']])]; }, $q->fetchAll());
}
function mdx_version_row(int $wid, int $id, int $vid): ?array { mdx_db(); $q = db()->prepare('SELECT * FROM media_versions WHERE workspace_id = ? AND file_id = ? AND id = ?'); $q->execute([$wid, $id, $vid]); return $q->fetch() ?: null; }
function mdx_thumbs_drop(int $wid, int $id): void { foreach (['.jpg', 'b.jpg', 'b.png', 'b.webp', 'c.jpg', 'c.png', 'c.webp', 'v.jpg', 'm.jpg', 'm.png', 'm.webp', 'w.jpg'] as $s) { $t = media_dir($wid) . '/thumbs/' . $id . $s; if (is_file($t)) @unlink($t); } }

/** يضع محتوى جديدًا في الملف نفسه ويحفظ السابق إصدارًا. $path ملف جاهز داخل مجلد الشركة، و$vid إصدار تُعاد حالته */
function mdx_swap(int $wid, int $id, string $path, string $mime, ?string $sha, int $vid = 0): array
{
    $pdo = db(); $full = media_dir($wid) . '/' . basename($path); $w = $h = null; $drop = []; $off = !media_boss(); // اعتماد الملف يخص محتواه السابق
    if (media_kind($mime) === 'image' && ($g = @getimagesize($full))) { [$w, $h] = [(int)$g[0], (int)$g[1]]; if (media_orient($full, $mime) >= 5) [$w, $h] = [$h, $w]; }
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT * FROM media_files WHERE workspace_id = ? AND id = ? AND deleted_at IS NULL FOR UPDATE'); $q->execute([$wid, $id]); $r = $q->fetch(); if (!$r) throw new RuntimeException(t('الملف لم يعد موجودًا. حدّث الصفحة.'));
        if ($vid) { $q = $pdo->prepare('DELETE FROM media_versions WHERE workspace_id = ? AND file_id = ? AND id = ? AND path = ?'); $q->execute([$wid, $id, $vid, $path]); if (!$q->rowCount()) throw new RuntimeException(t('هذا الإصدار لم يعد موجودًا.')); }
        $pdo->prepare('INSERT INTO media_versions (workspace_id, file_id, name, mime, size, width, height, path, sha1, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([$wid, $id, $r['name'], $r['mime'], $r['size'], $r['width'], $r['height'], $r['path'], $r['sha1'], mdx_uid()]);
        $ext = media_types()[$mime] ?? ''; $n = (string)$r['name']; if ($mime !== $r['mime'] && $ext !== '') $n = media_free_name($wid, (string)$r['folder'], mb_substr(preg_replace('/\.[a-z0-9]{1,5}$/i', '', $n), 0, 240) . '.' . $ext, $id);
        // الرابط العام القديم يخص المحتوى السابق، فيُنشأ غيره عند أول استخدام
        $pdo->prepare('UPDATE media_files SET name = ?, path = ?, mime = ?, size = ?, width = ?, height = ?, sha1 = ?, public_url = NULL, rev = rev + 1' . ($off && $r['state'] === 'ok' ? ", state = 'draft'" : '') . ' WHERE id = ?')->execute([$n, $path, $mime, (int)filesize($full), $w, $h, $sha, $id]);
        $q = $pdo->prepare('SELECT id, path FROM media_versions WHERE workspace_id = ? AND file_id = ? ORDER BY id DESC LIMIT 1000 OFFSET ' . MDX_VERS); $q->execute([$wid, $id]); $drop = $q->fetchAll();
        if ($drop) $pdo->prepare('DELETE FROM media_versions WHERE id IN (' . media_in($drop) . ')')->execute(array_column($drop, 'id'));
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    foreach ($drop as $d) @unlink(media_dir($wid) . '/' . basename((string)$d['path']));
    mdx_thumbs_drop($wid, $id); if ($off && $r['state'] === 'ok') mdx_log($wid, [$id], 'state', 'draft'); $back = media_recheck($wid, [$id]); return media_row(media_get($wid, $id)) + ($back ? ['back_posts' => $back] : []);
}
function mdx_new_path(string $mime): string { return date('Ymd') . '_' . bin2hex(random_bytes(8)) . '.' . (media_types()[$mime] ?? 'bin'); }
/** ملف مرفوع يحل محل محتوى ملف موجود من النوع نفسه */
function mdx_replace(int $wid, int $id, array $f): array
{
    $r = media_get($wid, $id); if (!$r || !empty($r['deleted_at'])) throw new RuntimeException(t('الملف لم يعد موجودًا. حدّث الصفحة.')); media_guard_files($wid, [$id]);
    $mime = media_check_upload($f); if (media_kind($mime) !== media_kind((string)$r['mime'])) throw new RuntimeException(t('الملف الجديد من نوع مختلف. اختر ملفًا من نوع الملف الحالي.'));
    $sha = @sha1_file($f['tmp_name']) ?: null; if ($sha && $sha === $r['sha1']) return media_row($r) + ['same' => true];
    $p = mdx_new_path($mime); $to = media_dir($wid) . '/' . $p; if (!move_uploaded_file($f['tmp_name'], $to)) throw new RuntimeException(t('ما قدرناش نحفظ الملف على السيرفر.')); @chmod($to, 0640); media_strip_file($to, $mime);
    try { $o = mdx_swap($wid, $id, $p, $mime, $sha); } catch (Throwable $e) { @unlink($to); throw $e; }
    mdx_log($wid, [$id], 'replace', (string)$f['name']); return $o;
}
function mdx_version_back(int $wid, int $id, int $vid): array
{
    $cur = media_get($wid, $id); if ($cur) media_need_mine($cur); media_guard_files($wid, [$id]); $v = mdx_version_row($wid, $id, $vid); if (!$v || !is_file(media_file_path($wid, $v))) throw new RuntimeException(t('هذا الإصدار لم يعد موجودًا.'));
    $o = mdx_swap($wid, $id, (string)$v['path'], (string)$v['mime'], $v['sha1'], $vid); mdx_log($wid, [$id], 'back', date('Y-m-d H:i', strtotime((string)$v['created_at']))); return $o;
}
/** عند الحذف النهائي: ملفات الإصدارات وسجلاتها */
function mdx_forget(int $wid, array $ids): void
{
    if (!$ids) return; $in = media_in($ids); $a = array_merge([$wid], array_values($ids));
    try { $q = db()->prepare("SELECT path FROM media_versions WHERE workspace_id = ? AND file_id IN ($in)"); $q->execute($a); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $p) @unlink(media_dir($wid) . '/' . basename((string)$p));
        foreach (['media_versions', 'media_events'] as $t) db()->prepare("DELETE FROM $t WHERE workspace_id = ? AND file_id IN ($in)")->execute($a); } catch (Throwable $e) {}
}

/** ضغط صورة أو تحويلها أو تصغيرها. $dry: يحسب الحجم الجديد ولا يحفظ */
function mdx_optimize(int $wid, int $id, string $fmt, int $max, bool $dry): array
{
    $r = media_get($wid, $id); if (!$r || !empty($r['deleted_at'])) throw new RuntimeException(t('الملف لم يعد موجودًا. حدّث الصفحة.')); $src = media_file_path($wid, $r); $m0 = (string)$r['mime']; $was = (int)$r['size']; $no = ['id' => $id, 'name' => (string)$r['name'], 'was' => $was, 'now' => $was, 'skip' => true];
    $fn = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp'][$m0] ?? ''; $to = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$fmt] ?? $m0;
    if ($fn === '' || !function_exists($fn) || ($m0 === 'image/webp' && !webp_still($src)) || ($to === 'image/webp' && !function_exists('imagewebp'))) return $no + ['why' => t('هذا النوع لا يُضغط')];
    if ($m0 === 'image/png' && strpos((string)@file_get_contents($src, false, null, 0, 4096), 'acTL') !== false) return $no + ['why' => t('هذا النوع لا يُضغط')];
    $g = @getimagesize($src); if (!$g || $g[0] * $g[1] > 40000000) return $no + ['why' => t('أبعاد الصورة كبيرة جدًا')];
    if (!$dry) { media_need_mine($r); media_guard_files($wid, [$id]); } if ($g[0] * $g[1] > 12000000) @ini_set('memory_limit', '512M');
    if (!($im = @$fn($src))) return $no + ['why' => t('تعذّرت قراءة الصورة')]; if (($o = media_orient($src, $m0)) > 1) $im = media_turn($im, $o);
    $w = imagesx($im); $h = imagesy($im); $k = $max >= 200 ? min(1, $max / max($w, $h)) : 1; $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k)); $c = imagecreatetruecolor($nw, $nh);
    if ($to === 'image/jpeg') imagefill($c, 0, 0, imagecolorallocate($c, 255, 255, 255)); else { imagealphablending($c, false); imagesavealpha($c, true); imagefill($c, 0, 0, imagecolorallocatealpha($c, 0, 0, 0, 127)); }
    imagecopyresampled($c, $im, 0, 0, 0, 0, $nw, $nh, $w, $h); imagedestroy($im); $p = mdx_new_path($to); $out = media_dir($wid) . '/' . $p;
    $ok = $to === 'image/jpeg' ? imagejpeg($c, $out, 82) : ($to === 'image/webp' ? imagewebp($c, $out, 82) : imagepng($c, $out, 9)); imagedestroy($c); clearstatcache(true, $out); $now = $ok ? (int)filesize($out) : 0;
    if (!$now) { @unlink($out); return $no + ['why' => t('تعذّرت قراءة الصورة')]; }
    if ($to === $m0 && $k === 1 && $now > $was * 0.95) { @unlink($out); return $no + ['why' => t('حجمها مناسب، ولا يفيد ضغطها')]; }
    if ($dry) { @unlink($out); return ['id' => $id, 'name' => (string)$r['name'], 'was' => $was, 'now' => $now]; }
    @chmod($out, 0640); try { $row = mdx_swap($wid, $id, $p, $to, @sha1_file($out) ?: null); } catch (Throwable $e) { @unlink($out); throw $e; }
    mdx_log($wid, [$id], 'small', media_fmt_size($was) . ' ← ' . media_fmt_size($now)); return ['id' => $id, 'name' => $row['name'], 'was' => $was, 'now' => $now, 'back_posts' => $row['back_posts'] ?? []];
}

/* ---------- التسمية والحالة والملاحظة والحقوق ---------- */
function mdx_labels(): array { return [0 => t('بلا لون'), 1 => t('أحمر'), 2 => t('برتقالي'), 3 => t('أصفر'), 4 => t('أخضر'), 5 => t('أزرق'), 6 => t('بنفسجي')]; }
function mdx_states(): array { return ['' => t('بلا حالة'), 'draft' => t('مسودة'), 'ok' => t('معتمد'), 'old' => t('قديم')]; }
function mdx_date(string $d): bool { return (bool)preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]); }
function mdx_meta(int $wid, array $ids, string $f, string $v, bool $boss): int
{
    $col = ['label' => 'label', 'state' => 'state', 'note' => 'note', 'rights' => 'rights_until'][$f] ?? ''; if ($col === '') throw new RuntimeException(t('طلب غير معروف.')); $x = $v;
    if ($f === 'label') { if (!ctype_digit($v) || (int)$v > 6) throw new RuntimeException(t('طلب غير معروف.')); $x = (int)$v; }
    if ($f === 'state') { if (!isset(mdx_states()[$v])) throw new RuntimeException(t('طلب غير معروف.'));
        if (!$boss) { $was = array_column(media_rows($wid, $ids), 'state'); if ($v === 'ok' || in_array('ok', $was, true)) throw new RuntimeException(t('اعتماد الملفات وإلغاء اعتمادها متاحان للمدير فقط.')); } }
    if ($f === 'note') { $x = trim($v) === '' ? null : trim($v); if (mb_strlen((string)$x) > 1000) throw new RuntimeException(t('الملاحظة أطول من 1000 حرف.')); }
    if ($f === 'rights') { if ($v !== '' && !mdx_date($v)) throw new RuntimeException(t('اكتب تاريخًا صحيحًا.')); $x = $v === '' ? null : $v; }
    if (!$boss) media_guard_files($wid, $ids);
    $n = 0; foreach (media_chunks($ids) as $c) { $w = 'workspace_id = ? AND deleted_at IS NULL AND id IN (' . media_in($c) . ')'; $q = db()->prepare("SELECT id FROM media_files WHERE $w AND NOT ($col <=> ?)"); $q->execute(array_merge([$wid], $c, [$x])); $ch = $q->fetchAll(PDO::FETCH_COLUMN); $q = db()->prepare("SELECT COUNT(*) FROM media_files WHERE $w"); $q->execute(array_merge([$wid], $c)); $n += (int)$q->fetchColumn();
        if ($ch) { db()->prepare("UPDATE media_files SET $col = ? WHERE $w")->execute(array_merge([$x, $wid], $c)); mdx_log($wid, $ch, $f, $f === 'note' ? '' : $v); } }
    return $n;
}
/** تسمية جماعية: رقم الملف => الاسم الجديد. الامتداد يبقى، والمتكرر يأخذ رقمًا. يعيد الأسماء السابقة للتراجع */
function mdx_rename_many(int $wid, array $names): array
{
    if (count($names) > 500) throw new RuntimeException(t('الحد الأقصى للتسمية مرة واحدة %s ملف.', 500)); $rs = media_rows($wid, array_keys($names)); media_guard_files($wid, array_keys($rs)); $was = []; $up = db()->prepare('UPDATE media_files SET name = ? WHERE workspace_id = ? AND id = ? AND deleted_at IS NULL');
    foreach ($rs as $id => $r) { if (!empty($r['deleted_at']) || !is_string($names[$id] ?? null)) continue; $n = trim((string)preg_replace('/[\x00-\x1f\/\\\\]+/u', '', $names[$id])); $e = pathinfo((string)$r['name'], PATHINFO_EXTENSION);
        if ($e !== '') { $n = preg_replace('/\.' . preg_quote($e, '/') . '$/iu', '', $n); if (trim($n) === '') continue; $n = mb_substr($n, 0, 250 - mb_strlen($e)) . '.' . $e; } $n = mb_substr($n, 0, 255); if ($n === '' || $n === $r['name']) continue;
        $n = media_free_name($wid, (string)$r['folder'], $n, $id); $up->execute([$n, $wid, $id]); $was[$id] = (string)$r['name']; mdx_log($wid, [$id], 'rename', $r['name'] . ' ← ' . $n); }
    return $was;
}

/* ---------- المجلدات: اللون والتثبيت ---------- */
function mdx_dirs(int $wid): array { $j = (array)json_decode((string)setting('media_dirs_' . $wid, '{}'), true); $u = (string)(int)mdx_uid(); return ['c' => (object)array_map('intval', (array)($j['c'] ?? [])), 'pin' => array_values(array_map('strval', (array)(($j['p'] ?? [])[$u] ?? [])))]; }
function mdx_dir_set(int $wid, array $dirs, string $f, int $v): void
{
    $dirs = array_values(array_filter(array_map('strval', $dirs), function ($d) use ($wid) { return $d !== '' && media_folder_exists($wid, $d); })); if (!$dirs) throw new RuntimeException(t('هذا المجلد غير موجود.')); $u = (string)(int)mdx_uid();
    setting_json_edit('media_dirs_' . $wid, function (array $j) use ($dirs, $f, $v, $u) { $c = (array)($j['c'] ?? []); $p = (array)($j['p'] ?? []);
        if ($f === 'color') foreach ($dirs as $d) { unset($c[$d]); if ($v > 0 && $v <= 6 && count($c) < 500) $c[$d] = $v; }
        else { $m = array_values(array_diff((array)($p[$u] ?? []), $dirs)); if ($v) $m = array_slice(array_merge($m, $dirs), -20); $p[$u] = $m; }
        return ['c' => $c, 'p' => $p]; });
}
/** بعد تغيير اسم مجلد أو نقله: لونه وتثبيته وقفل أسبابه تمشي معه */
function mdx_dir_moved(int $wid, string $old, string $new): void
{
    if (setting('media_dirs_' . $wid, '') === '') return; $m = function (string $f) use ($old, $new) { return $f === $old || strpos($f, $old . '/') === 0 ? $new . substr($f, strlen($old)) : $f; };
    setting_json_edit('media_dirs_' . $wid, function (array $j) use ($m) { $c = []; foreach ((array)($j['c'] ?? []) as $k => $v) $c[$m((string)$k)] = $v; $p = []; foreach ((array)($j['p'] ?? []) as $u => $l) $p[$u] = array_values(array_unique(array_map(function ($x) use ($m) { return $m((string)$x); }, (array)$l))); return ['c' => $c, 'p' => $p]; });
}

/* ---------- التصفية والمجلدات الذكية ---------- */
/** يقبل من الطلب ما هو معروف فقط */
function mdx_filter($j): array
{
    if (is_string($j)) $j = json_decode($j, true); if (!is_array($j)) return []; $o = []; $in = ['kind' => ['image', 'video', 'audio', 'doc'], 'size' => ['s', 'm', 'l', 'xl'], 'shape' => ['h', 'v', 's'], 'state' => ['draft', 'ok', 'old', 'none'], 'used' => ['1', '0'], 'rights' => ['exp', 'soon', 'has']];
    foreach ($in as $k => $l) if (is_scalar($j[$k] ?? null) && in_array((string)$j[$k], $l, true)) $o[$k] = (string)$j[$k];
    if (is_scalar($j['label'] ?? null) && preg_match('/^[1-6]$/', (string)$j['label'])) $o['label'] = (string)$j['label'];
    foreach (['from', 'to'] as $k) if (is_string($j[$k] ?? null) && mdx_date($j[$k])) $o[$k] = $j[$k];
    return $o;
}
function mdx_where(int $wid, array $x, array &$w, array &$a): void
{
    if (isset($x['kind'])) $w[] = $x['kind'] === 'doc' ? "mime NOT LIKE 'image/%' AND mime NOT LIKE 'video/%' AND mime NOT LIKE 'audio/%'" : "mime LIKE '" . $x['kind'] . "/%'";
    if (isset($x['size'])) $w[] = ['s' => 'size < 1048576', 'm' => 'size >= 1048576 AND size < 10485760', 'l' => 'size >= 10485760 AND size < 104857600', 'xl' => 'size >= 104857600'][$x['size']];
    if (isset($x['shape'])) $w[] = ['h' => 'width > height * 1.05', 'v' => 'height > width * 1.05', 's' => 'width > 0 AND height > 0 AND width <= height * 1.05 AND height <= width * 1.05'][$x['shape']];
    if (isset($x['state'])) { $w[] = 'state = ?'; $a[] = $x['state'] === 'none' ? '' : $x['state']; } if (isset($x['label'])) { $w[] = 'label = ?'; $a[] = (int)$x['label']; }
    if (isset($x['from'])) { $w[] = 'created_at >= ?'; $a[] = $x['from'] . ' 00:00:00'; } if (isset($x['to'])) { $w[] = 'created_at <= ?'; $a[] = $x['to'] . ' 23:59:59'; }
    if (isset($x['rights'])) { $d = date('Y-m-d'); if ($x['rights'] === 'has') $w[] = 'rights_until IS NOT NULL'; elseif ($x['rights'] === 'exp') { $w[] = 'rights_until < ?'; $a[] = $d; } else { $w[] = 'rights_until <= ?'; $a[] = date('Y-m-d', strtotime('+30 days')); } }
    if (isset($x['used'])) { $u = mdx_used($wid); $w[] = $u ? 'id ' . ($x['used'] === '1' ? '' : 'NOT ') . 'IN (' . implode(',', $u) . ')' : ($x['used'] === '1' ? '0 = 1' : '1 = 1'); }
}
/** أرقام الملفات التي سُجل لها استخدام: منشور أو رسالة أو إعلان أو خطة أو تصميم */
function mdx_used(int $wid): array
{
    static $c = []; if (isset($c[$wid])) return $c[$wid]; $s = []; $q = db()->prepare("SELECT DISTINCT file_id FROM media_usage WHERE workspace_id = ? AND ctx <> 'link'"); $q->execute([$wid]); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $i) $s[(int)$i] = 1;
    foreach ([["SELECT CONCAT_WS(',', media_id, media_ids, media_raw) x FROM cp_items WHERE workspace_id = ? AND (media_id IS NOT NULL OR media_ids IS NOT NULL OR media_raw IS NOT NULL)", '/\d+/', 0], ["SELECT data x FROM designs WHERE workspace_id = ? AND data LIKE '%file=%'", '/[?&;6]file=(\d+)/', 1]] as [$sql, $re, $g]) try { $q = db()->prepare($sql); $q->execute([$wid]); while (($x = $q->fetchColumn()) !== false) if (preg_match_all($re, (string)$x, $m)) foreach ($m[$g] as $i) if (strlen($i) < 10) $s[(int)$i] = 1; } catch (Throwable $e) { error_log('media used: ' . $e->getMessage()); }
    unset($s[0]); return $c[$wid] = array_keys($s);
}
function mdx_smart(int $wid): array { $o = []; foreach ((array)json_decode((string)setting('media_smart_' . $wid, '[]'), true) as $r) if (is_array($r) && isset($r['id'], $r['n'])) $o[] = ['id' => (string)$r['id'], 'n' => (string)$r['n'], 'q' => (string)($r['q'] ?? ''), 'x' => (object)mdx_filter($r['x'] ?? []), 'mine' => (int)($r['u'] ?? 0) === (int)mdx_uid()]; return $o; }
function mdx_smart_add(int $wid, string $n, string $q, array $x): void
{
    $n = mb_substr(trim($n), 0, 60); $q = mb_substr(trim($q), 0, 100); if ($n === '') throw new RuntimeException(t('اكتب اسمًا للمجلد الذكي.')); if ($q === '' && !$x) throw new RuntimeException(t('اختر شرطًا واحدًا على الأقل.')); $full = false; $u = (int)mdx_uid();
    setting_json_edit('media_smart_' . $wid, function (array $j) use ($n, $q, $x, $u, &$full) { if (count($j) >= 30) { $full = true; return $j; } $j[] = ['id' => bin2hex(random_bytes(4)), 'n' => $n, 'q' => $q, 'x' => $x, 'u' => $u]; return array_values($j); });
    if ($full) throw new RuntimeException(t('الحد الأقصى 30 مجلدًا ذكيًا. احذف واحدًا أولًا.'));
}
function mdx_smart_del(int $wid, string $id, bool $boss): void
{
    $ok = false; $u = (int)mdx_uid(); setting_json_edit('media_smart_' . $wid, function (array $j) use ($id, $boss, $u, &$ok) { return array_values(array_filter($j, function ($r) use ($id, $boss, $u, &$ok) { if ((string)($r['id'] ?? '') !== $id || (!$boss && (int)($r['u'] ?? 0) !== $u)) return true; $ok = true; return false; })); });
    if (!$ok) throw new RuntimeException(t('يحذف المجلد الذكي من أنشأه أو المدير.'));
}

/* ---------- أسماء موجودة قبل الرفع، وتقرير المساحة ---------- */
function mdx_clash(int $wid, array $l): array
{
    $o = []; $lk = media_locks($wid); $q = db()->prepare('SELECT * FROM media_files WHERE workspace_id = ? AND BINARY folder = ? AND name = ? AND deleted_at IS NULL LIMIT 1');
    foreach (array_slice($l, 0, 500) as $i => $x) { if (!is_array($x) || !is_string($x[0] ?? null) || !is_string($x[1] ?? null)) continue; $q->execute([$wid, media_folder_canon($wid, $x[0]), $x[1]]); if ($r = $q->fetch()) $o[$i] = ['id' => (int)$r['id'], 'kind' => media_kind((string)$r['mime']), 'lock' => isset($lk['f'][(int)$r['id']]) || media_dir_locked($lk['d'], (string)$r['folder'])]; }
    return $o;
}
function mdx_report(int $wid): array
{
    $s = function (string $sql) use ($wid) { $q = db()->prepare($sql); $q->execute([$wid]); return array_map('intval', $q->fetch(PDO::FETCH_NUM) ?: [0, 0]); }; $a = []; $w = []; mdx_where($wid, ['used' => '0'], $w, $a);
    $q = db()->prepare('SELECT * FROM media_files WHERE workspace_id = ? AND deleted_at IS NULL ORDER BY size DESC LIMIT 8'); $q->execute([$wid]);
    return ['all' => $s('SELECT COUNT(*), COALESCE(SUM(size), 0) FROM media_files WHERE workspace_id = ? AND deleted_at IS NULL'), 'unused' => $s('SELECT COUNT(*), COALESCE(SUM(size), 0) FROM media_files WHERE workspace_id = ? AND deleted_at IS NULL AND ' . $w[0]), 'trash' => $s('SELECT COUNT(*), COALESCE(SUM(size), 0) FROM media_files WHERE workspace_id = ? AND deleted_at IS NOT NULL'), 'vers' => $s('SELECT COUNT(*), COALESCE(SUM(size), 0) FROM media_versions WHERE workspace_id = ?'),
        'dup' => $s('SELECT COALESCE(SUM(n - 1), 0), COALESCE(SUM((n - 1) * z), 0) FROM (SELECT COUNT(*) n, MAX(size) z FROM media_files WHERE workspace_id = ? AND deleted_at IS NULL AND sha1 IS NOT NULL GROUP BY sha1 HAVING n > 1) d'), 'big' => array_map('media_row', $q->fetchAll())];
}
/** ما تحتاجه الواجهة مع أول صفحة */
function mdx_list_meta(int $wid): array
{
    $q = db()->prepare('SELECT COUNT(*) FROM media_files WHERE workspace_id = ? AND deleted_at IS NULL AND rights_until <= ?'); $q->execute([$wid, date('Y-m-d', strtotime('+30 days'))]);
    return ['dirx' => mdx_dirs($wid), 'smart' => mdx_smart($wid), 'rightsN' => (int)$q->fetchColumn(), 'lockWhy' => (object)(json_decode((string)setting('media_locks_' . $wid, '{}'), true)['w'] ?? [])];
}
function mdx_ui(): array
{
    return ['labels' => array_values(mdx_labels()), 'states' => mdx_states(), 'today' => date('Y-m-d'), 'soon' => date('Y-m-d', strtotime('+30 days')), 'lib' => url('compose'),
        'color' => t('لون المجلد'), 'label' => t('تسمية بلون'), 'state' => t('حالة الملف'), 'pin' => t('تثبيت في الوصول السريع'), 'unpin' => t('إلغاء التثبيت'), 'pins' => t('المثبتة'), 'smart' => t('مجلدات ذكية'), 'filter' => t('تصفية'), 'filterN' => t('التصفية: %s'), 'clear' => t('مسح التصفية'), 'apply' => t('عرض النتائج'), 'saveS' => t('حفظ كمجلد ذكي'), 'smartN' => t('اسم المجلد الذكي'), 'smartOk' => t('حُفظ المجلد الذكي، ويراه كل أعضاء الشركة.'), 'smartDel' => t('حذف المجلد الذكي «%s»؟ الملفات نفسها لا تتأثر.'), 'delS' => t('حذف المجلد الذكي'),
        'any' => t('الكل'), 'fKind' => t('النوع'), 'fSize' => t('الحجم'), 'fShape' => t('شكل الصورة'), 'fState' => t('الحالة'), 'fLabel' => t('اللون'), 'fUsed' => t('الاستخدام'), 'fRights' => t('حقوق الاستخدام'), 'from' => t('أُضيف من'), 'to' => t('إلى'),
        'oKind' => ['image' => t('صور'), 'video' => t('فيديو'), 'audio' => t('صوت'), 'doc' => t('ملفات')], 'oSize' => ['s' => t('أقل من 1 MB'), 'm' => t('من 1 إلى 10 MB'), 'l' => t('من 10 إلى 100 MB'), 'xl' => t('أكبر من 100 MB')], 'oShape' => ['h' => t('أفقي'), 'v' => t('رأسي'), 's' => t('مربع')], 'oState' => ['draft' => t('مسودة'), 'ok' => t('معتمد'), 'old' => t('قديم'), 'none' => t('بلا حالة')], 'oUsed' => ['1' => t('سبق استخدامه'), '0' => t('لم يُستخدم')], 'oRights' => ['exp' => t('انتهت مدتها'), 'soon' => t('انتهت أو تنتهي خلال 30 يومًا'), 'has' => t('لها تاريخ انتهاء')],
        'renMany' => t('إعادة تسمية المحدد'), 'pat' => t('نمط الاسم'), 'patH' => t('استخدم {name} للاسم الحالي و{n} للرقم و{date} لتاريخ الإضافة.'), 'find' => t('ابحث عن'), 'repl' => t('استبدله بـ'), 'startN' => t('يبدأ الرقم من'), 'prev' => t('معاينة'), 'doRen' => t('تغيير الأسماء'), 'renOk' => t('تغيّرت أسماء %s'), 'renNo' => t('لم يتغير أي اسم.'),
        'opt' => t('ضغط وتحويل'), 'optF' => t('الصيغة'), 'optK' => t('الصيغة الحالية'), 'optM' => t('أقصى طول للضلع'), 'optM0' => t('بلا تغيير'), 'optC' => t('احسب التوفير'), 'optGo' => t('تطبيق'), 'optWas' => t('الحجم الآن: %1$s، وبعد التطبيق: %2$s. التوفير %3$s.'), 'optNo' => t('لا توجد صورة تستفيد من هذا الضغط.'), 'optOk' => t('تم ضغط %1$s، ووفّرت %2$s.'), 'optH' => t('يُحفظ الأصل ضمن الإصدارات السابقة، ويمكنك استعادته.'), 'optJ' => t('الشفافية تصبح خلفية بيضاء في JPG.'), 'work' => t('جارٍ العمل %1$s من %2$s'),
        'vers' => t('الإصدارات السابقة'), 'versE' => t('لا توجد إصدارات سابقة.'), 'versB' => t('استعادة'), 'versQ' => t('استعادة هذا الإصدار؟ يُحفظ المحتوى الحالي ضمن الإصدارات السابقة.'), 'versOk' => t('استُعيد الإصدار.'), 'replace' => t('استبدال المحتوى'), 'replOk' => t('استُبدل المحتوى، وحُفظ السابق ضمن الإصدارات.'), 'replSame' => t('هذا هو المحتوى الحالي نفسه، فلم يتغير شيء.'), 'hist' => t('سجل الملف'), 'note' => t('ملاحظات'), 'noteOk' => t('حُفظت الملاحظة'), 'rights' => t('ينتهي حق الاستخدام في'), 'rightsNo' => t('بلا تاريخ'), 'rightsX' => t('إزالة التاريخ'), 'rExp' => t('انتهى حق الاستخدام'), 'rSoon' => t('ينتهي حق الاستخدام قريبًا'), 'rNav' => t('حقوق تنتهي'), 'rTo' => t('حتى %s'), 'savedM' => t('حُفظ التعديل'),
        'post' => t('إنشاء منشور من المحدد'), 'post10' => t('المنشور يقبل 10 ملفات على الأكثر.'), 'postNo' => t('اختر صورًا أو فيديو.'), 'report' => t('تقرير المساحة'), 'rAll' => t('المكتبة كلها'), 'rUn' => t('لم يُسجَّل لها استخدام'), 'rDup' => t('نسخ مكررة'), 'rTr' => t('في السلة'), 'rVer' => t('إصدارات سابقة'), 'rBig' => t('أكبر الملفات'), 'show' => t('عرض'), 'rNote' => t('«بلا استخدام» تعني أن الملف لم يظهر في منشور أو إعلان أو رسالة أو خطة أو تصميم داخل المنصة. راجعه قبل حذفه.'),
        'clT' => t('أسماء موجودة في المجلد'), 'clN' => t('%s بالاسم نفسه موجود في هذا المجلد. ماذا تريد؟'), 'clR' => t('استبدال المحتوى'), 'clRh' => t('يُحفظ السابق ضمن الإصدارات'), 'clK' => t('الاحتفاظ بالنسختين'), 'clKh' => t('يأخذ الجديد رقمًا في اسمه'), 'clS' => t('تخطي هذه الملفات'), 'clL' => t('المقفل أو المختلف في نوعه يُضاف باسم جديد.'),
        'why' => t('سبب القفل'), 'whyT' => t('قفل %s'), 'whyP' => t('مثل: شعار معتمد لا يتغير (اختياري)'), 'pickW' => t('بعض الملفات المختارة قديمة أو انتهى حق استخدامها: %s. هل تريد استخدامها؟')];
}
