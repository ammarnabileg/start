<?php
/** OneDrive: الرفع والتعديل داخل حساب العضو نفسه، بصلاحية Files.ReadWrite وحدها. لا يُحفظ في المنصة ملف ولا اسم ملف */
const OD_UP_MAX = 1024 * 1024 * 1024;
const OD_UNIT = 327680; // Microsoft تشترط أن يكون كل جزء من مضاعفات 320 KB
function od_rw(?array $m): bool { return !empty($m['rw']); }
function od_part(): int { $m = min(media_ini_bytes('upload_max_filesize'), media_ini_bytes('post_max_size') - 65536, 5 * 1024 * 1024); return max(1, intdiv($m, OD_UNIT)) * OD_UNIT; }
function media_ini_bytes(string $k): int { $v = trim((string)ini_get($k)); $n = (int)$v; if ($n <= 0) return 64 * 1024 * 1024; return $n * (['k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower(substr($v, -1))] ?? 1); }
function od_host(string $u): bool { return stripos($u, 'https://') === 0 && (bool)preg_match('/(^|\.)(sharepoint\.com|sharepoint\.us|sharepoint\.cn|svc\.ms|1drv\.com|microsoftpersonalcontent\.com|livefilestore\.com|onedrive\.com)$/', strtolower((string)parse_url($u, PHP_URL_HOST))); }
/** اسم يقبله OneDrive، وإلا رسالة واضحة */
function od_name(string $n): string
{
    $n = trim((string)preg_replace('/[\x00-\x1f]+/u', '', $n)); if ($n === '') throw new RuntimeException(t('اكتب الاسم أولًا.'));
    if (preg_match('/["*:<>?\/\\\\|]/', $n)) throw new RuntimeException(t('لا يقبل OneDrive هذه الرموز في الاسم: %s', "\u{2066}\" * : < > ? / \\ |\u{2069}"));
    if (mb_strlen($n) > 200) throw new RuntimeException(t('الاسم أطول من 200 حرف.'));
    if (substr($n, -1) === '.' || strpos($n, '~$') === 0 || preg_match('/^(\.lock|desktop\.ini|con|prn|aux|nul|com\d|lpt\d)$/i', $n)) throw new RuntimeException(t('لا يقبل OneDrive هذا الاسم. اختر اسمًا آخر.'));
    return $n;
}
function od_id(string $id): string { if (!preg_match(OD_ID, $id)) throw new RuntimeException(t('طلب غير صحيح.')); return $id; }
function od_item(string $id): string { return $id === '' ? '/me/drive/root' : '/me/drive/items/' . rawurlencode(od_id($id)); }
/** طلب كتابة. الرمز 409 يعني أن الاسم موجود */
function od_write(int $uid, string $method, string $path, ?array $body = null): array
{
    $m = od_get($uid); if (!$m) throw new RuntimeException(t('اربط OneDrive أولًا.'), 401); if (!od_rw($m)) throw new RuntimeException(t('ربطك الحالي للعرض فقط. فعّل التعديل أولًا.'), 402);
    try { return uc_ms_graph($method, $path, od_access($uid), $body); } catch (Throwable $e) {
        if (!preg_match('/^Microsoft (\d+)/', $e->getMessage(), $x)) throw $e; $st = (int)$x[1]; error_log('ms_drive w ' . $st);
        if ($st === 409) throw new RuntimeException(t('يوجد عنصر بالاسم نفسه في هذا المجلد.'), 409);
        if ($st === 423) throw new RuntimeException(t('الملف مفتوح الآن في برنامج آخر. أغلقه ثم حاول مرة أخرى.'));
        if ($st === 507) throw new RuntimeException(t('مساحة OneDrive ممتلئة.'));
        throw od_fail($st);
    }
}
function od_new_folder(int $uid, string $in, string $name, bool $have = false): array
{
    $name = od_name($name);
    try { $x = od_write($uid, 'POST', od_item($in) . '/children', ['name' => $name, 'folder' => new stdClass(), '@microsoft.graph.conflictBehavior' => 'fail']); }
    catch (RuntimeException $e) { if ($e->getCode() !== 409 || !$have) throw $e; $x = od_write($uid, 'GET', od_item($in) . ':/' . rawurlencode($name)); if (!isset($x['folder'])) throw $e; } // رفع مجلد: نستعمل الموجود
    return ['id' => (string)$x['id']];
}
function od_rename(int $uid, string $id, string $name): array { $x = od_write($uid, 'PATCH', od_item(od_id($id)), ['name' => od_name($name)]); return ['n' => (string)($x['name'] ?? $name)]; }
/** نقل أو نسخ أو حذف لعدة عناصر، حتى 10 في الطلب. يعيد ما تم وما تعذّر بسببه */
function od_many(int $uid, string $act, array $ids, string $to): array
{
    $ids = array_values(array_unique(array_filter($ids, function ($i) { return is_string($i) && preg_match(OD_ID, $i); }))); if (!$ids || count($ids) > 10) throw new RuntimeException(t('طلب غير صحيح.')); $ref = null; $ok = []; $bad = [];
    if ($act !== 'delete') { if ($to === '' || $act === 'copy') { $r = od_write($uid, 'GET', od_item($to) . '?$select=id,parentReference'); $ref = ['id' => (string)$r['id']]; if ($act === 'copy' && !empty($r['parentReference']['driveId'])) $ref['driveId'] = (string)$r['parentReference']['driveId']; } else $ref = ['id' => od_id($to)]; }
    foreach ($ids as $id) try {
        if ($act === 'delete') od_write($uid, 'DELETE', od_item($id)); elseif ($act === 'move') { if ($id === $ref['id']) throw new RuntimeException(t('لا يُنقل المجلد إلى داخله.')); od_write($uid, 'PATCH', od_item($id), ['parentReference' => $ref]); } else od_write($uid, 'POST', od_item($id) . '/copy?@microsoft.graph.conflictBehavior=rename', ['parentReference' => $ref]);
        $ok[] = $id;
    } catch (RuntimeException $e) { if (in_array($e->getCode(), [401, 402], true)) throw $e; $bad[] = ['i' => $id, 'e' => uc_ms_say($e)]; }
    if ($ok) log_activity('drive.' . $act, (string)count($ok)); // العدد فقط
    return ['done' => $ok, 'bad' => $bad];
}
/** جلسة رفع: $id ملف يُستبدل محتواه، وإلا ملف جديد في $in. $how: fail أو rename أو replace */
function od_up_url(int $uid, string $in, string $name, int $size, string $how, string $id = ''): string
{
    if ($size < 1) throw new RuntimeException(t('الملف فارغ.')); if ($size > OD_UP_MAX) throw new RuntimeException(t('الملف أكبر من %s.', "\u{2066}" . media_fmt_size(OD_UP_MAX) . "\u{2069}"));
    $p = $id !== '' ? od_item(od_id($id)) . '/createUploadSession' : od_item($in) . ':/' . rawurlencode(od_name($name)) . ':/createUploadSession';
    $u = (string)(od_write($uid, 'POST', $p, ['item' => ['@microsoft.graph.conflictBehavior' => $id !== '' || $how === 'replace' ? 'replace' : ($how === 'rename' ? 'rename' : 'fail')]])['uploadUrl'] ?? '');
    if (!od_host($u)) { error_log('ms_drive up host'); throw new RuntimeException(t('تعذّر الرفع إلى OneDrive. حاول مرة أخرى.')); } return $u;
}
/** يرسل جزءًا إلى رابط الرفع المؤقت. يعيد بيانات الملف بعد آخر جزء، و[] قبله */
function od_up_put(string $u, string $b, int $from, int $size): array
{
    if (!od_host($u)) throw new RuntimeException(t('طلب غير صحيح.')); $n = strlen($b); $ch = net_curl_init($u); // الرابط موقّع، فلا نرسل معه رمز الدخول
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => 'PUT', CURLOPT_POSTFIELDS => $b, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 100, CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream', 'Expect:', 'Content-Range: bytes ' . $from . '-' . ($from + $n - 1) . '/' . $size]]);
    $raw = curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); $last = $from + $n >= $size;
    if ($st === 202 && !$last) return []; if (($st === 200 || $st === 201) && $last) return (array)json_decode((string)$raw, true);
    error_log('ms_drive up ' . $st); if ($st === 409) throw new RuntimeException(t('يوجد عنصر بالاسم نفسه في هذا المجلد.'), 409); if ($st === 507) throw new RuntimeException(t('مساحة OneDrive ممتلئة.')); throw new RuntimeException(t('تعذّر الرفع إلى OneDrive. حاول مرة أخرى.'), $st === 0 || $st >= 500 || $st === 429 ? 503 : 0);
}
/** ملف من مكتبة الوسائط إلى OneDrive */
function od_from_lib(int $uid, int $wid, int $fid, string $in): void
{
    $r = media_get($wid, $fid); $p = $r ? media_file_path($wid, $r) : ''; if (!$r || !empty($r['deleted_at']) || !is_file($p)) throw new RuntimeException(t('الملف غير موجود.'));
    $size = (int)filesize($p); $name = trim((string)preg_replace('/["*:<>?\/\\\\|]+/', '-', (string)$r['name']), " ."); $u = od_up_url($uid, $in, $name, $size, 'rename'); $h = fopen($p, 'rb'); $at = 0;
    try { while ($at < $size) { $b = (string)stream_get_contents($h, 16 * OD_UNIT); if ($b === '') throw new RuntimeException(t('تعذّر الرفع إلى OneDrive. حاول مرة أخرى.')); od_up_put($u, $b, $at, $size); $at += strlen($b); } } finally { fclose($h); }
}
/** أفعال الكتابة من المتصفح */
function od_act(int $uid, int $wid, string $act, array $p): array
{
    $s = function (string $k) use ($p): string { return is_string($p[$k] ?? null) ? $p[$k] : ''; };
    if ($act === 'mkdir') return od_new_folder($uid, $s('in'), $s('name'), $s('have') === '1');
    if ($act === 'rename') return od_rename($uid, $s('id'), $s('name'));
    if (in_array($act, ['move', 'copy', 'delete'], true)) return od_many($uid, $act, (array)json_decode($s('ids'), true), $s('to'));
    if ($act === 'up') { $z = (int)$s('size'); $u = od_up_url($uid, $s('in'), $s('name'), $z, $s('how'), $s('id')); return ['tok' => encrypt_secret(json_encode([$uid, $u, $z, time()]))]; }
    if ($act === 'part' || $act === 'stop') {
        $k = json_decode((string)decrypt_secret($s('tok')), true); if (!is_array($k) || count($k) !== 4 || (int)$k[0] !== $uid || $k[3] < time() - 86400) throw new RuntimeException(t('انتهت صلاحية الرفع. ابدأ من جديد.'));
        if ($act === 'stop') { if (od_host($k[1])) { $ch = net_curl_init($k[1]); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => 'DELETE', CURLOPT_TIMEOUT => 15]); curl_exec($ch); curl_close($ch); } return []; }
        $f = $_FILES['b'] ?? null; $from = (int)$s('from'); $b = is_array($f) && is_string($f['tmp_name'] ?? null) && (int)$f['error'] === 0 && is_uploaded_file($f['tmp_name']) ? (string)file_get_contents($f['tmp_name']) : ''; $n = strlen($b);
        if ($n < 1 || $from < 0 || $from % OD_UNIT || $from + $n > $k[2] || ($from + $n < $k[2] && $n % OD_UNIT)) throw new RuntimeException(t('تعذّر الرفع إلى OneDrive. حاول مرة أخرى.'));
        $x = od_up_put($k[1], $b, $from, (int)$k[2]); if ($x) log_activity('drive.upload', '1'); return ['done' => (bool)$x, 'id' => (string)($x['id'] ?? '')];
    }
    if ($act === 'lib') { od_from_lib($uid, $wid, (int)$s('fid'), $s('in')); log_activity('drive.upload', '1'); return []; }
    throw new RuntimeException(t('طلب غير صحيح.'));
}
/** تنزيل مباشر من Microsoft برابط مؤقت، بلا حد حجم ولا مرور بالخادم */
function od_link(int $uid, string $id): string
{
    $u = (string)(od_api($uid, '/me/drive/items/' . rawurlencode(od_id($id)))['@microsoft.graph.downloadUrl'] ?? ''); if (!od_host($u)) throw new RuntimeException(t('تعذّر تنزيل الملف من OneDrive. حاول مرة أخرى.')); return $u;
}
function od_ui_edit(int $uid): array
{
    return ['rw' => od_rw(od_get($uid)), 'js' => 'assets/media-od.js?v=' . asset_v('assets/media-od.js'), 'part' => od_part(), 'upMax' => OD_UP_MAX, 'mxT' => media_fmt_size(OD_MAX), 'x' => ['ro' => t('للعرض فقط. فعّل التعديل لترفع الملفات وتنقلها وتغيّر أسماءها من هنا.'), 'rwOn' => t('تفعيل التعديل'), 'rwOk' => t('فُعّل التعديل في OneDrive.'), 'roGo' => t('ربط للعرض فقط'), 'open' => t('فتح في OneDrive'), 'edit' => t('تعديل في Office'), 'toLib' => t('أضف إلى مكتبة الوسائط'), 'send' => t('نسخ إلى OneDrive'), 'sent' => t('نُسخت إلى OneDrive: %s'), 'sending' => t('جارٍ النسخ إلى OneDrive… %1$s من %2$s'), 'pasteL' => t('لصق ملفات المكتبة هنا'), 'delQ' => t('حذف %s من OneDrive؟ تجدها في سلة محذوفات OneDrive نفسها.'), 'deleted' => t('نُقلت إلى سلة OneDrive: %s'), 'moved' => t('نُقلت: %s'), 'copied' => t('بدأ النسخ: %s. تظهر النسخ خلال لحظات.'), 'partly' => t('تعذّر بعضها: %s'), 'renamed' => t('تغيّر الاسم.'), 'made' => t('أُنشئ المجلد.'), 'upd' => t('رُفعت إلى OneDrive: %s'), 'saved' => t('حُفظت النسخة في OneDrive.'), 'here' => t('انقل إلى هنا'), 'copyH' => t('انسخ إلى هنا'), 'pickD' => t('اختر المجلد'), 'noD' => t('لا توجد مجلدات فرعية.'), 'more' => t('إجراءات'), 'n' => t('المحدد: %s'), 'clr' => t('إلغاء التحديد'), 'drop' => t('أفلت الملفات لترفعها إلى OneDrive'), 'clash' => t('ملفات بالاسم نفسه موجودة في OneDrive'), 'clashN' => t('%s بالاسم نفسه موجود في هذا المجلد. ماذا تريد؟'), 'clashR' => t('يحتفظ OneDrive بالإصدار السابق'), 'bigL' => t('أكبر من %s، فلا تُضاف إلى المكتبة.', "\u{2066}" . media_fmt_size(OD_MAX) . "\u{2069}"), 'empty' => t('المجلد فارغ. اسحب ملفاتك إلى هنا أو اضغط «ارفع ملفات».'), 'busy' => t('انتظر حتى يكتمل الرفع.')]];
}
