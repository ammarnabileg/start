<?php
/**
 * فحص الصور المولّدة بقراءة نصها على الخادم (دون ذكاء اصطناعي ولا رصيد)، ولون الشعار المناسب للخلفية، ورصيد الصور
 */

/** كلمات الصورة ومواضعها: [[الكلمة, الثقة, س, ص, العرض, الارتفاع]] */
function cim_words(string $file): array
{
    if (!is_file($file) || !function_exists('shell_exec')) return [];
    static $bin = null; if ($bin === null) $bin = trim((string)@shell_exec('command -v tesseract 2>/dev/null')); if ($bin === '') return [];
    $out = (string)@shell_exec('OMP_THREAD_LIMIT=1 timeout 15 ' . escapeshellarg($bin) . ' ' . escapeshellarg($file) . ' stdout -l ara+eng --psm 11 tsv 2>/dev/null'); $o = [];
    foreach (explode("\n", $out) as $l) { $c = explode("\t", $l); if (count($c) < 12 || !is_numeric($c[10]) || (float)$c[10] < 50) continue; $w = trim((string)$c[11]); if (mb_strlen(preg_replace('/[^\p{L}\p{N}]/u', '', $w)) < 3) continue; $o[] = [$w, (float)$c[10], (int)$c[6], (int)$c[7], (int)$c[8], (int)$c[9]]; }
    return $o;
}
function cim_norm(string $w): string { return strtr(mb_strtolower((string)preg_replace('/[^\p{L}\p{N}]/u', '', (string)preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $w))), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']); }

/** ملاحظات الصورة رموزًا: [[الرمز, القيمة]]. $box مكان الشعار أو null */
function cim_judge(array $words, string $head, ?array $box = null): array
{
    $q = []; $hw = []; foreach (preg_split('/\s+/u', $head) as $w) if (mb_strlen($w = cim_norm($w)) > 2) $hw[$w] = 0;
    $like = function (string $w) use (&$hw) { foreach ($hw as $h => $n) { if ($w === (string)$h || (strlen($w) < 200 && mb_strlen($w) > 3 && mb_strlen((string)$h) > 3 && similar_text($w, (string)$h, $pc) && $pc >= 78)) return (string)$h; } return ''; };
    $ex = []; $over = false; $seen = [];
    foreach ($words as [$w, $c, $x, $y, $ww, $h]) {
        if (preg_match('~(?:www\.|https?:|\.(?:com|net|org|sa|ae|io)\b|@[A-Za-z]{3})~i', $w)) { $q['url'] = $w; continue; }
        $n = cim_norm($w); $m = $like($n);
        if ($m !== '') { $hw[$m]++; $seen[$m][] = [$x, $y, $ww, $h]; }
        elseif ($c >= 82 && (preg_match('/^[a-z]{4,}$/', $n) ? 1 : mb_strlen($n) > 3 && $c >= 88)) $ex[$n] = trim($w, " \t.,:;!؟?|-«»\"'");
        if ($box && $c >= 70 && $x < $box[0] + $box[2] && $x + $ww > $box[0] && $y < $box[1] + $box[3] && $y + $h > $box[1]) $over = true;
    }
    if (count($ex) > 0) $q['extra'] = implode('، ', array_slice(array_values($ex), 0, 4));
    $twice = array_filter($hw, function ($n) { return $n > 1; }); if (count($hw) > 1 ? count($twice) >= max(2, count($hw) * 0.6) : count($twice) === 1) $q['twice'] = 1; elseif ($twice) foreach ($seen as $k => $b) if (count($b) > 1 && abs($b[0][1] - $b[1][1]) < $b[0][3] * 0.6 && abs($b[0][0] - $b[1][0]) < ($b[0][2] + $b[1][2])) { $q['word'] = $k; break; }
    if ($hw && count($words) >= 2 && !array_filter($hw)) $q['diff'] = 1;
    if ($over) $q['logo'] = 1;
    $o = []; foreach ($q as $k => $v) $o[] = [$k, $v]; return $o;
}

/** يفحص صورة المنشور المولّدة بالنص داخلها ويحفظ الملاحظات معها */
function cim_scan(array $it, array $p, int $mid, string $head): void
{
    try {
        $wid = (int)ws('id'); $m = media_get($wid, $mid); if (!$m) return; $f = media_file_path($wid, $m); $sz = @getimagesize($f); if (!$sz) return;
        $o = ($it['logo'] ?? null) ?: cpl_opts($p); $box = null; $lg = function_exists('kb_logo') ? kb_logo($wid) : null;
        if ($lg && (!isset($o['logo_on']) || $o['logo_on']) && ($ls = @getimagesize(media_file_path($wid, $lg)))) $box = cpl_logo_box($o, $sz[0], $sz[1], $ls[0] / max(1, $ls[1]));
        save_setting('cpl_img_' . (int)$it['id'], json_encode(['m' => $mid, 'q' => cim_judge(cim_words($f), $head, $box)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    } catch (Throwable $e) { error_log('cim_scan: ' . $e->getMessage()); }
}
/** ملاحظات الصورة الحالية بلغة العرض */
function cim_notes(array $it): array
{
    if (($it['fmt'] ?? '') !== 'image' || empty($it['media_raw'][0])) return []; $s = json_decode((string)setting('cpl_img_' . (int)$it['id'], ''), true); if (!is_array($s) || (int)($s['m'] ?? 0) !== (int)$it['media_raw'][0]) return [];
    $o = []; foreach ((array)($s['q'] ?? []) as [$k, $v]) { $v = (string)$v; $x = ['url' => t('الصورة: فيها عنوان موقع أو حساب غير حقيقي (%s)', $v), 'extra' => t('الصورة: فيها نص زائد (%s)', $v), 'twice' => t('الصورة: العنوان مكتوب مرتين'), 'word' => t('الصورة: كلمة مكررة (%s)', $v), 'diff' => t('الصورة: قد يختلف النص المكتوب عن العنوان. راجعها'), 'logo' => t('الصورة: النص تحت الشعار. حرّك الشعار أو أعد التوليد')][$k] ?? ''; if ($x !== '') $o[] = $x; }
    return $o;
}

/** لون الشعار حين لا يظهر على خلفيته: white أو black، أو orig إن كان واضحًا */
function cim_logo_tint($im, $lo, array $box): string
{
    [$x, $y, $w, $h] = $box; $W = imagesx($im); $H = imagesy($im); $lw = imagesx($lo); $lh = imagesy($lo); $L = function ($c) { $f = function ($v) { $v /= 255; return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4; }; return 0.2126 * $f(($c >> 16) & 255) + 0.7152 * $f(($c >> 8) & 255) + 0.0722 * $f($c & 255); };
    $s = 0; $n = 0; $all = 0; for ($i = 0; $i < 40; $i++) for ($j = 0; $j < 40; $j++) { $all++; $c = imagecolorat($lo, (int)(($i + 0.5) * $lw / 40), (int)(($j + 0.5) * $lh / 40)); if ((($c >> 24) & 127) < 60) { $s += $L($c); $n++; } }
    if (!$n || $n > $all * 0.9) return 'orig'; $a = $s / $n; // شعار بخلفية مصمتة: يظهر دائمًا
    $s = 0; $n = 0; for ($i = 0; $i < 30; $i++) for ($j = 0; $j < 30; $j++) { $px = (int)($x + ($i + 0.5) * $w / 30); $py = (int)($y + ($j + 0.5) * $h / 30); if ($px < 0 || $py < 0 || $px >= $W || $py >= $H) continue; $s += $L(imagecolorat($im, $px, $py)); $n++; }
    if (!$n) return 'orig'; $b = $s / $n; if ((max($a, $b) + 0.05) / (min($a, $b) + 0.05) >= 1.9) return 'orig';
    return $b > 0.35 ? 'black' : 'white';
}

/** هل بقي رصيد لتوليد الصور؟ '' نعم، أو رسالة واضحة. لا يمنع شيئًا إن تعذّرت القراءة */
function cim_balance(string $kind): string
{
    if (!function_exists('img_or_conn') || ($kind !== 'video' && img_provider() !== 'openrouter')) return ''; $c = img_or_conn(); $key = (string)($c['credentials']['api_key'] ?? ''); if ($key === '') return '';
    $k = 'cim_bal_' . (int)ws('id'); $s = json_decode((string)setting($k, ''), true); $left = null;
    if (is_array($s) && (int)($s['t'] ?? 0) > time() - 90) $left = $s['v'];
    else { try { $left = ai_key_info($key)['limit_remaining'] ?? null; } catch (Throwable $e) { return ''; } save_setting($k, json_encode(['t' => time(), 'v' => $left])); }
    return $left !== null && (float)$left < 0.05 ? t('رصيد OpenRouter المتبقي %s دولار، ولا يكفي للتوليد. اشحن الرصيد ثم أعد المحاولة.', number_format(max(0, (float)$left), 2)) : '';
}

/** يكمل الشرائح الناقصة وحدها من كاروسيل وُلّد بعضه */
function cim_missing(array $it): array
{
    $st = db()->prepare('SELECT slide, status FROM cp_jobs WHERE item_id = ? AND kind = "carousel" ORDER BY id'); $st->execute([(int)$it['id']]); $l = []; foreach ($st->fetchAll() as $r) $l[(int)$r['slide']] = $r['status'];
    $n = count(array_slice($it['carousel'], 0, CFL_MAX)); $m = []; for ($i = 0; $i < $n; $i++) if (($l[$i] ?? '') !== 'done') $m[] = $i; return count($m) < $n ? $m : [];
}
