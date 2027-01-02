<?php
/** المكتبة: تنظيف الصور من بيانات الكاميرا (المكان والجهاز) دون إعادة ضغطها، ومن يعدّل الملف، وعودة المنشور إلى المراجعة عند تغيّر ملفه */

/** يحذف من بايتات الصورة بيانات المكان والجهاز والتعليقات. البكسلات والألوان والاتجاه كما هي، وما لا يُفهم يعود كما هو */
function media_strip(string $b, string $mime): string
{
    if ($mime === 'image/jpeg') return media_strip_jpg($b);
    if ($mime === 'image/png') {
        if (substr($b, 0, 8) !== "\x89PNG\r\n\x1a\n") return $b; $o = substr($b, 0, 8); $p = 8; $n = strlen($b);
        while ($p + 12 <= $n) { $l = unpack('N', substr($b, $p, 4))[1]; $t = substr($b, $p + 4, 4); if ($p + 12 + $l > $n) return $b; if (!in_array($t, ['eXIf', 'tEXt', 'zTXt', 'iTXt'], true)) $o .= substr($b, $p, 12 + $l); $p += 12 + $l; if ($t === 'IEND') return $o; }
        return $b;
    }
    if ($mime === 'image/webp') {
        if (substr($b, 0, 4) !== 'RIFF' || substr($b, 8, 4) !== 'WEBP') return $b; $o = ''; $p = 12; $n = strlen($b);
        while ($p + 8 <= $n) { $t = substr($b, $p, 4); $l = unpack('V', substr($b, $p + 4, 4))[1]; if ($p + 8 + $l > $n) return $b; $c = substr($b, $p, 8 + $l + ($l & 1)); if ($t === 'VP8X' && $l >= 10) $c[8] = chr(ord($c[8]) & ~0x0C); if ($t !== 'EXIF' && $t !== 'XMP ') $o .= $c; $p += 8 + $l + ($l & 1); }
        return $o === '' ? $b : 'RIFF' . pack('V', strlen($o) + 4) . 'WEBP' . $o;
    }
    return $b;
}
function media_strip_jpg(string $b): string
{
    if (substr($b, 0, 2) !== "\xFF\xD8") return $b; $n = strlen($b); $p = 2; $head = ''; $o = ''; $turn = 1;
    while (true) {
        while ($p < $n && $b[$p] === "\xFF" && ($b[$p + 1] ?? '') === "\xFF") $p++; // حشو مسموح بين الأجزاء
        if ($p + 2 > $n || $b[$p] !== "\xFF") return $b;
        $m = ord($b[$p + 1]); if ($m === 0xD9) { $o .= "\xFF\xD9"; break; } // ما بعد نهاية الصورة لا يُنقل: قد يكون فيديو الصورة الحية ببياناته
        if ($p + 4 > $n) return $b; $l = unpack('n', substr($b, $p + 2, 2))[1]; if ($l < 2 || $p + 2 + $l > $n) return $b; $seg = substr($b, $p, 2 + $l); $d = substr($seg, 4, 32); $p += 2 + $l;
        if ($m === 0xE1 && strncmp($d, "Exif\0", 5) === 0 && $turn === 1) $turn = media_exif_turn(substr($seg, 10));
        $keep = $m === 0xE0 || $m === 0xEE || ($m === 0xE2 && strncmp($d, 'ICC_PROFILE', 11) === 0) || ($m < 0xE0 && $m !== 0xFE) || ($m > 0xEF && $m !== 0xFE);
        if ($keep) { if ($m === 0xE0) $head .= $seg; else $o .= $seg; }
        if ($m === 0xDA) { // بيانات الصورة حتى العلامة التالية
            if (!preg_match('/\xFF[^\x00\xD0-\xD7\xFF]/', $b, $x, PREG_OFFSET_CAPTURE, $p)) return $b;
            $o .= substr($b, $p, $x[0][1] - $p); $p = $x[0][1];
        }
    }
    $ex = $turn > 1 ? "\xFF\xE1\x00\x22Exif\0\0MM\x00\x2A\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01\x00" . chr($turn) . "\x00\x00\x00\x00\x00\x00" : '';
    return "\xFF\xD8" . $head . $ex . $o;
}
/** اتجاه الصورة من جزء Exif (1 إلى 8) */
function media_exif_turn(string $t): int
{
    $le = substr($t, 0, 2) === 'II'; if (!$le && substr($t, 0, 2) !== 'MM') return 1; $u2 = $le ? 'v' : 'n'; $at = strlen($t) >= 8 ? unpack($le ? 'V' : 'N', substr($t, 4, 4))[1] : 0; if ($at < 8 || $at + 2 > strlen($t)) return 1;
    $c = unpack($u2, substr($t, $at, 2))[1];
    for ($i = 0; $i < $c; $i++) { $e = substr($t, $at + 2 + $i * 12, 12); if (strlen($e) < 12) return 1; if (unpack($u2, $e)[1] === 0x0112) { $v = unpack($u2, substr($e, 8, 2))[1]; return $v >= 1 && $v <= 8 ? $v : 1; } }
    return 1;
}
const MEDIA_STRIP = ['image/jpeg', 'image/png', 'image/webp'];
/** ينظف ملفًا في مكانه */
function media_strip_file(string $p, string $mime): void
{
    if (!in_array($mime, MEDIA_STRIP, true) || !is_file($p) || filesize($p) > 80 * 1048576) return; $b = (string)@file_get_contents($p); $c = media_strip($b, $mime);
    if ($c !== $b && $c !== '' && @file_put_contents($p . '.c', $c) === strlen($c)) { @chmod($p . '.c', 0640); if (!@rename($p . '.c', $p)) @unlink($p . '.c'); clearstatcache(true, $p); } elseif (is_file($p . '.c')) @unlink($p . '.c');
}
/** مسار آمن للخروج من الشركة (زائر رابط أو مزوّد): الأصل إن كان نظيفًا، وإلا نسخة منظفة محفوظة بجانب المصغرات */
function media_clean_path(int $wid, array $r): string
{
    $p = media_file_path($wid, $r); $m = (string)$r['mime']; if (!in_array($m, MEDIA_STRIP, true) || !is_file($p) || filesize($p) > 80 * 1048576) return $p;
    $t = media_dir($wid) . '/thumbs/' . (int)$r['id'] . 'm.' . ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$m]; if (is_file($t) && filemtime($t) >= filemtime($p)) return $t;
    $b = (string)@file_get_contents($p); $c = media_strip($b, $m); if ($c === $b || $c === '') return $p;
    if (!is_dir(dirname($t))) @mkdir(dirname($t), 0750, true); $x = $t . '.' . bin2hex(random_bytes(4)); if (@file_put_contents($x, $c) !== strlen($c) || !@rename($x, $t)) { @unlink($x); throw new RuntimeException(t('حدث خطأ، حاول مرة أخرى.')); } @chmod($t, 0640);
    return $t;
}
/** نسخة مؤقتة من صورة مرجعية قبل إرسالها إلى مزوّد خارجي: بلا بيانات الكاميرا، والكبيرة تُصغّر */
function media_ref_copy(string $f): string
{
    $m = (string)(mime_content_type($f) ?: ''); if (!in_array($m, MEDIA_STRIP, true)) return $f; $t = (string)tempnam(sys_get_temp_dir(), 'rf'); if (!@copy($f, $t)) { @unlink($t); throw new RuntimeException(t('تعذّرت قراءة الصورة')); }
    register_shutdown_function(function () use ($t) { if (is_file($t)) @unlink($t); }); if (function_exists('upload_shrink_file')) upload_shrink_file($t); media_strip_file($t, $m); return $t;
}

/* ---------- من يعدّل الملف ---------- */
function media_boss(): bool { return can('media.manage') || is_ws_owner(); }
/** تعديل محتوى ملف لمن رفعه أو لمدير المكتبة */
function media_mine(array $r): bool { return media_boss() || ((int)($r['uploaded_by'] ?? 0) > 0 && (int)$r['uploaded_by'] === (int)mdx_uid()); }
function media_need_mine(array $r): void { if (!media_mine($r)) throw new RuntimeException(t('هذا الملف رفعه زميل لك. يعدّله هو أو مدير المكتبة.')); }

/** ملف مستخدم في منشورات معتمدة تغيّر أو حُذف على يد من لا يعتمد المنشورات: تعود مسودات، ويصل إشعار إلى صاحب الخطة ومالك الشركة. يرجع أرقامها */
function media_recheck(int $wid, array $ids): array
{
    $set = array_flip(array_map('intval', $ids)); if (!$set || can('posts.manage')) return []; $hit = [];
    $q = db()->prepare("SELECT i.id, i.seq, i.plan_id, p.user_id, CONCAT_WS(',', i.media_id, i.media_ids) x FROM cp_items i JOIN cp_plans p ON p.id = i.plan_id WHERE i.workspace_id = ? AND i.status = 'approved' AND (i.media_id IS NOT NULL OR i.media_ids IS NOT NULL)"); $q->execute([$wid]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) if (preg_match_all('/\d+/', (string)$r['x'], $m)) foreach ($m[0] as $x) if (isset($set[(int)$x])) { $hit[(int)$r['id']] = $r; break; }
    if (!$hit) return []; $up = db()->prepare("UPDATE cp_items SET status = 'draft' WHERE id = ? AND workspace_id = ? AND status = 'approved'"); $seq = []; $who = [];
    foreach ($hit as $id => $r) { $up->execute([$id, $wid]); if ($up->rowCount()) { $seq[] = (int)$r['seq']; if ((int)$r['user_id']) $who[(int)$r['user_id']] = 1; } } if (!$seq) return [];
    $l = implode('، ', array_slice($seq, 0, 20)); log_activity('content.recheck', $l);
    try { $q = db()->prepare("SELECT user_id FROM workspace_users WHERE workspace_id = ? AND role = 'owner' AND status = 'active'"); $q->execute([$wid]); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $u) $who[(int)$u] = 1; unset($who[(int)mdx_uid()]);
        foreach (array_keys($who) as $u) notif_add($wid, $u, null, 'approval', ['غيّر %s ملفًا مستخدمًا في منشورات معتمدة، فعادت إلى المراجعة: %s', (string)(current_user()['name'] ?? ''), $l]); } catch (Throwable $e) { error_log('media recheck: ' . $e->getMessage()); }
    return $seq;
}
function media_recheck_text(array $seq): string { return $seq ? t('هذا الملف مستخدم في منشورات معتمدة، فعادت إلى المراجعة: %s', implode('، ', array_slice($seq, 0, 20))) : ''; }

/* ---------- روابط المشاركة ---------- */
/** منشئ الرابط ما زال عضوًا في الشركة. من أُزيل أو أُوقف تتوقف روابطه، وتعود إن عاد */
function media_share_alive(array $s): bool
{
    if (empty($s['created_by'])) return true; static $c = []; $k = (int)$s['workspace_id'] . '|' . (int)$s['created_by']; if (isset($c[$k])) return $c[$k];
    $q = db()->prepare("SELECT 1 FROM users u LEFT JOIN workspace_users w ON w.user_id = u.id AND w.workspace_id = ? AND w.status = 'active' WHERE u.id = ? AND u.status = 'active' AND (w.user_id IS NOT NULL OR u.role = 'admin')"); $q->execute([(int)$s['workspace_id'], (int)$s['created_by']]); return $c[$k] = (bool)$q->fetchColumn();
}
/** روابط فعالة أنشأها غير هذا العضو على المجلد أو ما بداخله */
function media_shares_others(int $wid, string $folder): int
{
    $q = db()->prepare('SELECT workspace_id, created_by FROM media_shares WHERE workspace_id = ? AND (BINARY folder = ? OR BINARY folder LIKE ?) AND (expires_at IS NULL OR expires_at > ?) AND NOT (created_by <=> ?)'); $q->execute([$wid, $folder, addcslashes($folder, '%_\\') . '/%', date('Y-m-d H:i:s'), mdx_uid()]);
    return count(array_filter($q->fetchAll(PDO::FETCH_ASSOC), 'media_share_alive'));
}
/** المجلد أو مجلد فوقه له رابط مشاركة فعال: ما يدخله يراه من معه الرابط */
function media_folder_shared(int $wid, string $folder): bool
{
    if ($folder === '') return false; $a = []; $p = ''; foreach (explode('/', $folder) as $x) $a[] = $p = $p === '' ? $x : $p . '/' . $x;
    $q = db()->prepare('SELECT workspace_id, created_by FROM media_shares WHERE workspace_id = ? AND BINARY folder IN (' . media_in($a) . ') AND (expires_at IS NULL OR expires_at > ?)'); $q->execute(array_merge([$wid], $a, [date('Y-m-d H:i:s')]));
    return (bool)array_filter($q->fetchAll(PDO::FETCH_ASSOC), 'media_share_alive');
}
function media_shared_text(int $wid, string $folder): string { return media_folder_shared($wid, $folder) ? t('هذا المجلد مشارك برابط، فما يُضاف إليه يراه من معه الرابط.') : ''; }
const MEDIA_VIEW_MAX = 1600;
/** رابط «عرض فقط»: الصورة بحجم الشاشة لا أصلها */
function media_view_path(int $wid, array $r): string
{
    $p = media_clean_path($wid, $r); $m = (string)$r['mime']; $fn = ['image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/webp' => 'imagecreatefromwebp'][$m] ?? '';
    if ($fn === '' || !function_exists($fn) || ($m === 'image/webp' && !webp_still($p)) || !($g = @getimagesize($p)) || max($g[0], $g[1]) <= MEDIA_VIEW_MAX) return $p;
    $src = media_file_path($wid, $r); $t = media_dir($wid) . '/thumbs/' . (int)$r['id'] . 'w.jpg'; if (is_file($t) && filemtime($t) >= filemtime($src)) return $t; if ($g[0] * $g[1] > 40000000) return media_thumb_path($wid, $r);
    if ($g[0] * $g[1] > 12000000) @ini_set('memory_limit', '512M'); if (!($im = @$fn($p))) return media_thumb_path($wid, $r); $w = imagesx($im); $h = imagesy($im); $k = MEDIA_VIEW_MAX / max($w, $h); $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
    $o = imagecreatetruecolor($nw, $nh); imagefill($o, 0, 0, imagecolorallocate($o, 255, 255, 255)); imagecopyresampled($o, $im, 0, 0, 0, 0, $nw, $nh, $w, $h); imagedestroy($im); if (($tn = media_orient($p, $m)) > 1) $o = media_turn($o, $tn);
    if (!is_dir(dirname($t))) @mkdir(dirname($t), 0750, true); $x = $t . '.' . bin2hex(random_bytes(4)); $ok = imagejpeg($o, $x, 82) && @rename($x, $t); imagedestroy($o); if (!$ok) { @unlink($x); return media_thumb_path($wid, $r); } return $t;
}
