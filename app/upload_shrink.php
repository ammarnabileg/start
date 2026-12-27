<?php
/**
 * تصغير تلقائي للصور الكبيرة المرفوعة في أي مكان في المنصة (احتياطي على الخادم بعد التصغير في المتصفح).
 * أي صورة JPEG/PNG/WebP أكبر من 2 ميجا أو ضلعها أكبر من 2560px بتتصغر في مكانها قبل ما الصفحة تقراها.
 */
function upload_shrink_file(string $tmp): ?int
{
    if (!function_exists('imagecreatefromstring') || !is_file($tmp)) return null;
    $sz = (int)filesize($tmp); $info = @getimagesize($tmp); if (!$info) return null;
    [$w, $h, $type] = $info; $L = 2560;
    if ($sz <= 2 * 1048576 && max($w, $h) <= $L) return null;
    if ($type === IMAGETYPE_WEBP || $type === IMAGETYPE_PNG) { $hd = (string)file_get_contents($tmp, false, null, 0, 4096); if (($type === IMAGETYPE_WEBP && substr($hd, 12, 4) === 'VP8X' && (ord($hd[20] ?? "\0") & 2)) || ($type === IMAGETYPE_PNG && strpos($hd, 'acTL') !== false)) return null; } // صورة متحركة: التصغير يحولها إلى لقطة ثابتة
    if (!in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $w * $h > 60000000) return null;
    @ini_set('memory_limit', '512M');
    $src = @imagecreatefromstring((string)file_get_contents($tmp)); if (!$src) return null;
    $k = min(1, $L / max($w, $h)); $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
    $dst = $src;
    if ($k < 1) { $dst = imagecreatetruecolor($nw, $nh); imagealphablending($dst, false); imagesavealpha($dst, true); imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h); imagedestroy($src); }
    if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) { // صور الهاتف: إعادة الحفظ تُسقط بيانات الاتجاه، فنعدّل الصورة بعد تصغيرها (بعده لا قبله: نسختان بالحجم الأصلي تتجاوزان الذاكرة)
        $o = (int)((@exif_read_data($tmp))['Orientation'] ?? 1); $deg = [3 => 180, 4 => 180, 5 => -90, 6 => -90, 7 => 90, 8 => 90][$o] ?? 0;
        if ($deg) { $rt = imagerotate($dst, $deg, 0); if (!$rt) { imagedestroy($dst); return null; } imagedestroy($dst); $dst = $rt; }
        if (in_array($o, [2, 4, 5, 7], true)) imageflip($dst, IMG_FLIP_HORIZONTAL);
    }
    $out = $tmp . '.s';
    $ok = $type === IMAGETYPE_JPEG ? imagejpeg($dst, $out, 86) : ($type === IMAGETYPE_WEBP ? imagewebp($dst, $out, 86) : (imagesavealpha($dst, true) && imagepng($dst, $out, 9)));
    imagedestroy($dst);
    if (!$ok || !is_file($out) || filesize($out) >= $sz) { @unlink($out); return null; }
    @rename($out, $tmp); clearstatcache(true, $tmp); return (int)filesize($tmp);
}

function upload_shrink_all(): void
{
    if (($_GET['p'] ?? '') === 'media' && !empty($_POST['orig'])) return; // اختار المستخدم في المكتبة رفع الصور بحجمها الأصلي
    if (($_GET['p'] ?? '') === 'phone_kyc') return; // مستندات الهوية: تُرسل كما هي دون إعادة ضغط قد تجعلها غير مقروءة فتُرفض
    foreach ($_FILES as $key => $f) {
        if (!isset($f['tmp_name'])) continue;
        if (is_array($f['tmp_name'])) {
            array_walk_recursive($_FILES[$key]['tmp_name'], function ($tmp, $i) use ($key) {
                // فقط مصفوفة بمستوى واحد (files[]) - الشائعة في المنصة
                if (is_string($tmp) && ($_FILES[$key]['error'][$i] ?? 1) === UPLOAD_ERR_OK && ($n = upload_shrink_file($tmp)) !== null) $_FILES[$key]['size'][$i] = $n;
            });
        } elseif (($f['error'] ?? 1) === UPLOAD_ERR_OK && ($n = upload_shrink_file((string)$f['tmp_name'])) !== null) $_FILES[$key]['size'] = $n;
    }
}
