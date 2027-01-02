<?php
/* أدوات الكاروسيل: عدد الشرائح، وتوليد شريحة واحدة، وملف PDF للينكدإن. لا جداول هنا ولا طلبات ذكاء اصطناعي */
const CFL_MAX = 10;

/** عدد شرائح الخطة: من 3 إلى 10، والمبدئي 5 */
function cfl_slides($v): int { $n = is_numeric($v) ? (int)$v : 5; return max(3, min(CFL_MAX, $n)); }

/** ترتيب أدوار الشرائح كما يُطلب من النموذج */
function cfl_roles(int $n): string
{
    if ($n === 5) return 'Hook, Problem, Insight, Solution, CTA';
    if ($n < 5) return implode(', ', array_slice(['Hook', 'Problem', 'Solution'], 0, $n - 1)) . ', CTA';
    return 'Hook, Problem, then ' . ($n - 4) . ' separate Insight slides (one distinct idea each, never a repeat), Solution, CTA';
}

/** عنوان شريحة تغيّر بعد التوليد: تُطبع العناوين من جديد على الصور الخام بلا رصيد، أو يُقال لماذا بقيت الصور كما هي */
function cfl_titles_changed(array $old, array $new): array
{
    if ($new['fmt'] !== 'carousel' || !$new['media_ids']) return [];
    $c = function (array $it, string $k): array { return array_map(function ($s) use ($k) { return trim((string)($s[$k] ?? '')); }, array_values((array)$it['carousel'])); };
    $p = cpl_plan((int)$new['plan_id']); if (!$p) return []; $tv = is_array($new['txt_opts']) ? $new['txt_opts'] : []; $ai = (string)(($tv['design_mode'] ?? null) ?: (cpl_opts($p)['design_mode'] ?? '')) === 'ai';
    if ($c($old, 'title') === $c($new, 'title') && (!$ai || $c($old, 'body') === $c($new, 'body'))) return [];
    if ($ai) return ['warn' => t('حُفظت الشرائح. صورها ما زالت بالنص السابق لأنه مرسوم داخلها، فأعد تصميم كل شريحة عدّلتها من قائمة الشرائح.')];
    if (!empty($new['has_doc'])) return ['warn' => t('حُفظت الشرائح. للصور تصميم عدّلته بيدك، فبقيت كما هي.')];
    try { $n = cpl_recompose((int)$new['id']); if ($n) return ['item' => $n + $new]; } catch (Throwable $e) { error_log('cfl_titles: ' . $e->getMessage()); }
    return ['warn' => t('حُفظت الشرائح، وتعذّر تحديث صورها. أعد المحاولة بعد قليل.')];
}

/** صور الشرائح الجاهزة لمنشور، بترتيبها */
function cfl_images(array $it): array
{
    $wid = (int)ws('id'); $o = [];
    foreach ((array)$it['media_ids'] as $m) { $r = media_get($wid, (int)$m); if (!$r || !empty($r['deleted_at']) || media_kind((string)$r['mime']) !== 'image') continue; $f = media_file_path($wid, $r); if (is_file($f)) $o[] = $f; }
    return array_slice($o, 0, CFL_MAX);
}

/** ملف PDF: كل شريحة صفحة بمقاسها. الصور JPEG داخل الملف مباشرة، بلا مكتبات */
function cfl_pdf(array $files): string
{
    $pg = [];
    foreach ($files as $f) {
        $s = @getimagesize($f); if (!$s || $s[0] < 1 || $s[1] < 1 || $s[0] * $s[1] > 40000000) continue;
        $im = @imagecreatefromstring((string)file_get_contents($f)); if (!$im) continue;
        $w = imagesx($im); $h = imagesy($im); $c = imagecreatetruecolor($w, $h); imagefill($c, 0, 0, imagecolorallocate($c, 255, 255, 255)); imagecopy($c, $im, 0, 0, 0, 0, $w, $h);
        ob_start(); imagejpeg($c, null, 92); $pg[] = [$w, $h, (string)ob_get_clean()]; unset($im, $c);
    }
    if (!$pg) throw new RuntimeException(t('لا توجد صور شرائح جاهزة لهذا المنشور.'));
    $ob = [1 => '<</Type/Catalog/Pages 2 0 R>>', 2 => '<</Type/Pages/Count ' . count($pg) . '/Kids[' . implode(' ', array_map(function ($i) { return (3 + $i * 3) . ' 0 R'; }, array_keys($pg))) . ']>>'];
    foreach ($pg as $i => [$w, $h, $d]) {
        $n = 3 + $i * 3; $W = round($w * .75, 2); $H = round($h * .75, 2); $q = "q $W 0 0 $H 0 0 cm /I Do Q";
        $ob[$n] = "<</Type/Page/Parent 2 0 R/MediaBox[0 0 $W $H]/Resources<</XObject<</I " . ($n + 1) . ' 0 R>>>>/Contents ' . ($n + 2) . ' 0 R>>';
        $ob[$n + 1] = "<</Type/XObject/Subtype/Image/Width $w/Height $h/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/DCTDecode/Length " . strlen($d) . ">>\nstream\n" . $d . "\nendstream";
        $ob[$n + 2] = '<</Length ' . strlen($q) . ">>\nstream\n" . $q . "\nendstream";
    }
    $o = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $at = [];
    foreach ($ob as $n => $b) { $at[$n] = strlen($o); $o .= "$n 0 obj\n$b\nendobj\n"; }
    $x = strlen($o); $o .= 'xref' . "\n0 " . (count($ob) + 1) . "\n0000000000 65535 f \n"; foreach ($at as $p) $o .= sprintf("%010d 00000 n \n", $p);
    return $o . 'trailer<</Size ' . (count($ob) + 1) . "/Root 1 0 R>>\nstartxref\n$x\n%%EOF";
}
