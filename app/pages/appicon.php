<?php
/* أيقونة التطبيق ديناميكية: نفس شعار الشريط الجانبي (تدرّج الهوية + أول حرف من اسم التطبيق) */
$sz = (int)($_GET['s'] ?? 192); if ($sz < 16 || $sz > 1024) $sz = 192; $mask = ($_GET['m'] ?? '') === '1'; // أندرويد يقص الأيقونة بشكله: خلفية كاملة، والمحتوى داخل 80%
$name = trim((string)setting('site_name', '')) ?: t('لوحة النشر');
$letter = mb_substr($name, 0, 1, 'UTF-8');
header('Content-Type: image/png'); header_remove('Pragma'); header_remove('Expires'); header('Cache-Control: private, max-age=' . (isset($_GET['v']) ? '31536000, immutable' : '86400')); // العنوان يحمل بصمة الاسم والأيقونة، فيتغير معهما
$tag = '"' . substr(sha1($sz . '|' . (int)$mask . '|' . app_icon_v()), 0, 16) . '"'; header('ETag: ' . $tag); if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $tag) { http_response_code(304); exit; }
// أيقونة مرفوعة من إعدادات المنصة لها الأولوية
$up = ROOT_DIR . '/uploads/branding/app-icon.png'; $own = setting('app_icon', '') === '1' && is_file($up);
if (!$own && brand_is_ungiz()) $up = ROOT_DIR . '/assets/' . ($mask ? 'icon-512.png' : 'ungiz-icon.png'); // أيقونة الهوية: ممتلئة لأندرويد، ومدوّرة الزوايا لغيره
if (($own || brand_is_ungiz()) && is_file($up) && function_exists('imagecreatefromstring')) {
    $src = @imagecreatefromstring((string)file_get_contents($up));
    if ($src) {
        $sw = imagesx($src); $sh = imagesy($src); $out = imagecreatetruecolor($sz, $sz); imagesavealpha($out, true); imagealphablending($out, false); imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127)); imagealphablending($out, true);
        if ($mask) imagefilledrectangle($out, 0, 0, $sz, $sz, imagecolorallocate($out, 255, 255, 255));
        $k = $mask ? min($sz / $sw, $sz / $sh) * ($own ? 0.8 : 1) : max($sz / $sw, $sz / $sh); $nw = (int)round($sw * $k); $nh = (int)round($sh * $k); // cover
        imagecopyresampled($out, $src, (int)(($sz - $nw) / 2), (int)(($sz - $nh) / 2), 0, 0, $nw, $nh, $sw, $sh);
        imagepng($out); imagedestroy($src); imagedestroy($out); exit;
    }
}
if (!function_exists('imagecreatetruecolor')) { http_response_code(404); exit; }
$im = imagecreatetruecolor($sz, $sz); imagesavealpha($im, true); imagealphablending($im, false);
$bg = imagecolorallocate($im, 12, 210, 115);
if ($mask) imagefilledrectangle($im, 0, 0, $sz, $sz, $bg);
else { // زوايا مدوّرة فوق خلفية شفافة
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127)); $rad = (int)round($sz * 0.22); $e = $sz - 1;
    imagefilledrectangle($im, $rad, 0, $e - $rad, $e, $bg); imagefilledrectangle($im, 0, $rad, $e, $e - $rad, $bg);
    foreach ([[$rad, $rad], [$e - $rad, $rad], [$rad, $e - $rad], [$e - $rad, $e - $rad]] as $c) imagefilledellipse($im, $c[0], $c[1], $rad * 2, $rad * 2, $bg);
}
// الحرف أبيض في النص
imagealphablending($im, true);
$white = imagecolorallocate($im, 255, 255, 255);
$isArabic = (bool)preg_match('/\x{0600}-\x{06FF}/u', $letter) || (bool)preg_match('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}]/u', $letter);
$cands = $isArabic ? [ROOT_DIR . '/assets/fonts/app.ttf', '/usr/share/fonts/opentype/unifont/unifont.otf', '/usr/share/fonts/opentype/unifont/unifont_jp.otf'] : [ROOT_DIR . '/assets/fonts/app.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'];
$font = null; foreach ($cands as $ff) if (is_file($ff)) { $font = $ff; break; }
if ($font && function_exists('imagettftext')) {
    $fs = (int)round($sz * ($isArabic ? 0.46 : 0.5) * ($mask ? 0.8 : 1)); $bb = imagettfbbox($fs, 0, $font, $letter); $tw = $bb[2] - $bb[0]; $th = $bb[1] - $bb[7];
    $x = (int)round(($sz - $tw) / 2 - $bb[0]); $y = (int)round(($sz + $th) / 2 - $bb[1]);
    imagettftext($im, $fs, 0, $x, $y, $white, $font, $letter);
} else { $m = (int)($sz * 0.32); imagefilledrectangle($im, $m, $m, $sz - $m, $sz - $m, $white); }
imagepng($im); imagedestroy($im); exit;
