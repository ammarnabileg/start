<?php
/** الربط بالسحب: التوقيع المصوّر، ورمز QR، وصور بطاقات العمل، وجهات اتصال Outlook. القراءة على خادمنا بأداة Tesseract، بلا ذكاء اصطناعي ولا خدمة خارجية */
const MPI_MAX = 120; // صور تُقرأ في السحبة

/** صورة آمنة الحجم والنوع، بمقاس يناسب القراءة. null لغير ذلك */
function mpi_open(string $raw)
{
    $z = @getimagesizefromstring($raw); if (!$z || !in_array($z[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true) || $z[0] < 90 || $z[1] < 30 || $z[0] * $z[1] > 16000000) return null; $g = @imagecreatefromstring($raw); return $g ?: null;
}
/** نسخة على خلفية بيضاء بعرض محدد */
function mpi_fit($g, int $w)
{
    $x = imagesx($g); $y = imagesy($g); $h = max(1, (int)round($y * $w / $x)); if ($h > 2600) { $w = max(1, (int)round($w * 2600 / $h)); $h = 2600; } $n = imagecreatetruecolor($w, $h); imagefill($n, 0, 0, (int)imagecolorallocate($n, 255, 255, 255)); imagecopyresampled($n, $g, 0, 0, 0, 0, $w, $h, $x, $y); return $n;
}
function mpi_ocr($g): string
{
    static $ok = null; if ($ok === null) $ok = function_exists('shell_exec') && trim((string)@shell_exec('command -v tesseract 2>/dev/null')) !== ''; if (!$ok) return '';
    $n = mpi_fit($g, imagesx($g) < 700 ? imagesx($g) * 2 : min(1700, imagesx($g))); imagefilter($n, IMG_FILTER_GRAYSCALE); $f = tempnam(sys_get_temp_dir(), 'mpi'); if (!$f) return '';
    try { imagepng($n, $f); $t = (string)@shell_exec('OMP_THREAD_LIMIT=1 timeout 12 tesseract ' . escapeshellarg($f) . ' - -l eng+ara --psm 6 2>/dev/null'); } finally { @unlink($f); }
    return (string)preg_replace('/(?<=[A-Z0-9])\s?@\s?(?=[A-Z0-9])/iu', '@', mb_scrub(mb_substr($t, 0, 8000), 'UTF-8'));
}
function mpi_qr($g): string
{
    try { $n = mpi_fit($g, min(800, max(300, imagesx($g)))); $f = tempnam(sys_get_temp_dir(), 'mpq'); if (!$f) return ''; try { require_once __DIR__ . '/../vendor/autoload.php'; imagepng($n, $f); $t = (new \Zxing\QrReader($f))->text(['TRY_HARDER' => false]); } finally { @unlink($f); } return is_string($t) ? mb_scrub(mb_substr($t, 0, 4000), 'UTF-8') : ''; } catch (Throwable $e) { return ''; }
}
/** محتوى الرمز: بطاقة، أو رابط يخص صاحبها. [البريد => بياناته]، والمفتاح '' لما لا بريد فيه */
function mpi_code(string $q): array
{
    if ($q === '') return []; if (stripos($q, 'BEGIN:VCARD') !== false) { if ($o = mps_vcf($q)) return $o; $o = mps_vcf((string)preg_replace('/END:VCARD/i', "EMAIL:x@qr.invalid\nEND:VCARD", $q)); return $o ? ['' => reset($o)] : []; }
    if (stripos($q, 'MECARD:') === 0) { $d = []; $em = ''; foreach (explode(';', substr($q, 7)) as $x) { [$k, $v] = array_pad(explode(':', $x, 2), 2, ''); $k = strtoupper($k); if ($k === 'N') $d['n'] = trim(implode(' ', array_reverse(array_map('trim', explode(',', $v))))); elseif ($k === 'EMAIL') $em = mb_strtolower(trim($v)); elseif ($k === 'TEL' && ($n = mps_phone($v, mps_cc($em))) !== '') $d[mps_mob($n) ? 'mob' : 'off'] = $n; } return $d ? [$em => $d] : []; }
    $d = mps_nums('⟦' . trim($q) . '⟧', ''); if ($u = vendors_linkedin_in($q)) $d['li'] = $u; return $d ? ['' => $d] : [];
}
/** صورة مرفقة: من فيها من شركات القائمة. $me: صاحب الرسالة إن كانت الصورة في توقيعه [الاسم، البريد] */
function mpi_read(string $raw, callable $ok, ?array $me): array
{
    static $seen = []; $h = sha1($raw); if (!$me && isset($seen[$h])) return []; if ($me && ($seen[$h] ?? '') === '-') return []; $seen[$h] = ''; $g = mpi_open($raw); if (!$g) { $seen[$h] = '-'; return []; } $o = [];
    foreach (mpi_code(mpi_qr($g)) as $e => $d) { if ($e === '' && $me) $e = $me[1]; if ($e !== '' && ($ok($e) || ($me && $e === $me[1]))) $o[$e] = ['via' => 'qr'] + $d; }
    $t = mpi_ocr($g); if (trim($t) === '') { if (!$o) $seen[$h] = '-'; return $o; }
    $mine = $me && array_filter([mps_first($me[0]), mps_first((string)preg_replace('/\d+/', '', (string)strstr($me[1], '@', true)))], function ($f) use ($t) { return $f !== '' && preg_match('/(?<![\p{L}])' . preg_quote($f, '/') . '(?![\p{L}])/iu', $t); }); // صورة بلا اسمه قد تكون لزميله
    if ($me && !$mine) return $o; if ($me) { $d = mps_sig($me[0], $me[1], mps_text($t, false)); if ($d) $o[$me[1]] = ($o[$me[1]] ?? []) + $d + ['im' => 1]; elseif (!$o && !preg_match('/\d{6}/', $t)) $seen[$h] = '-'; }
    else foreach (mps_doc($t, $ok)['f'] as $e => $d) { $d['via'] = 'img'; if (!isset($d['title'])) { $s = mps_sig((string)($d['n'] ?? ''), $e, mps_text($t, false)); if (preg_match('/^\S+$/u', (string)($d['n'] ?? '')) && isset($s['ne'])) $d['n'] = $s['ne']; $d += $s; } $o[$e] = ($o[$e] ?? []) + $d + ['im' => 1]; }
    return $o;
}
/** صور توقيع رسالة واحدة: المدرجة في ما كتبه المرسل نفسه */
function mpi_sigs(array $bx, string $path, array $cid): array
{
    $l = []; foreach ((array)(mi_get($bx['id'], $bx['em'], $path . '?$select=id,name,size,contentType,isInline,microsoft.graph.fileAttachment/contentId&$top=30')['value'] ?? []) as $a) { $s = (int)($a['size'] ?? 0); if (strpos((string)($a['contentType'] ?? ''), 'image/') !== 0 || $s < 5000 || $s > 3000000) continue; $c = trim((string)($a['contentId'] ?? ''), '<>'); if ($c !== '' ? !in_array($c, $cid, true) : empty($a['isInline'])) continue; $l[] = [$s, (string)$a['id']]; }
    rsort($l); return array_column(array_slice($l, 0, 2), 1);
}

/** جهات اتصال Outlook لصاحب البريد، إن سمح بقراءتها. نأخذ منها من يخص شركات القائمة فقط */
function mpi_people(array $r): void
{
    $uid = (int)$r['user_id']; $em = (string)$r['box']; if ((int)$r['box_id'] !== $uid || !mg_get($uid, 'con', $em)) return; $ok = mpl_ok($r); $t0 = time(); $u = '/me/contacts?$top=200&$select=displayName,emailAddresses,mobilePhone,businessPhones,jobTitle,department,businessAddress';
    for ($i = 0; $i < 25 && $u !== '' && time() - $t0 < 25; $i++) { $j = uc_ms_graph('GET', $u, mg_access($uid, 'con', $em)); $f = [];
        foreach ((array)($j['value'] ?? []) as $c) foreach ((array)($c['emailAddresses'] ?? []) as $a) { $e = mb_strtolower(trim((string)($a['address'] ?? ''))); if ($e === '' || !$ok($e)) continue; $cc = mps_cc($e); $d = ['n' => mpl_name((string)($c['displayName'] ?? ''), $e), 'via' => 'con', 'title' => (string)($c['jobTitle'] ?? ''), 'dept' => (string)($c['department'] ?? ''), 'mob' => mps_phone((string)($c['mobilePhone'] ?? ''), $cc), 'off' => mps_phone((string)(((array)($c['businessPhones'] ?? []))[0] ?? ''), $cc), 'city' => (string)($c['businessAddress']['city'] ?? '')]; $f[$e] = array_filter($d, 'strlen'); }
        if ($f) { db()->beginTransaction(); try { mpl_put($r, $f); db()->commit(); } catch (Throwable $e) { db()->rollBack(); throw $e; } }
        $n = (string)($j['@odata.nextLink'] ?? ''); $u = preg_match('#^https://graph\.microsoft\.com/v1\.0(/me/contacts\?.+)$#', $n, $m) ? $m[1] : ''; }
}
