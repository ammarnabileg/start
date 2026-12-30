<?php
/** صور محادثات Teams وملفاتها وبطاقاتها داخل المنصة. القراءة بحساب العضو نفسه: لا يرى إلا ما تتيحه له Microsoft، ولا يُحفظ أي ملف هنا */
const TF_PERM = 'Files.Read.All'; // ملفات المحادثات في OneDrive من أرسلها، فلا يكفي Files.Read. موافقة العضو نفسه، وقد تشترط شركته موافقة المسؤول
const TF_OFFICE = ['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf'];
const TF_NEED = 403; // كود «ينقص الإذن»: الصفحة تعرض زر السماح
function tf_auth_url(int $uid): string
{
    $m = tm_get($uid); if (!$m) throw new RuntimeException(t('اربط Teams أولًا.'), 401); $l = (int)($m['lvl'] ?? 1);
    uc_ms_auth_url($uid); $_SESSION['ms_tm'] = $l; $c = uc_ms_cfg(); // الرجوع كربط Teams نفسه، والموافقة تشمل الملفات
    return 'https://login.microsoftonline.com/' . rawurlencode($c['tenant']) . '/oauth2/v2.0/authorize?' . http_build_query(['client_id' => $c['id'], 'response_type' => 'code', 'redirect_uri' => uc_ms_redirect(), 'response_mode' => 'query', 'scope' => tm_scope($l) . ' ' . TF_PERM, 'state' => $_SESSION['ms_oauth_state'], 'login_hint' => (string)$m['email']]);
}
function tf_access(int $uid): string
{
    $m = tm_access($uid); $x = json_decode((string)decrypt_secret((string)setting('uc_tf_' . $uid, '')), true);
    if (is_array($x) && ($x['id'] ?? '') === $m['id'] && (int)($x['exp'] ?? 0) > time()) return (string)$x['a'];
    try { $t = uc_ms_token(['grant_type' => 'refresh_token', 'refresh_token' => $m['refresh'], 'scope' => 'offline_access ' . TF_PERM], (int)$m['ws']); }
    catch (Throwable $e) { if (preg_match('/AADSTS(65001|65004|90094|90095|50105)|consent_required|interaction_required/', $e->getMessage())) throw new RuntimeException(t('لعرض ملفات المحادثات هنا نحتاج إذنك بقراءتها. نقرأ الملف عند فتحك له فقط، ولا نحفظه.'), TF_NEED); if (($w = uc_ms_why($e)) !== '') throw new RuntimeException($w); throw new RuntimeException(t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.')); }
    if (!preg_match('#(^|[\s/])files\.read(write)?\.all#i', (string)($t['scope'] ?? ''))) throw new RuntimeException(t('لعرض ملفات المحادثات هنا نحتاج إذنك بقراءتها. نقرأ الملف عند فتحك له فقط، ولا نحفظه.'), TF_NEED);
    save_setting('uc_tf_' . $uid, encrypt_secret(json_encode(['id' => $m['id'], 'a' => $t['access_token'], 'exp' => time() + (int)($t['expires_in'] ?? 3600) - 120]))); return (string)$t['access_token'];
}
/** رابط ملف في SharePoint أو OneDrive للأعمال. '' لغير ذلك */
function tf_url(string $u): string { return strlen($u) <= 3000 && preg_match('~^https://([a-z0-9-]+\.)+sharepoint\.com/~i', $u) ? $u : ''; }
function tf_ext(string $n): string { return strtolower((string)pathinfo($n, PATHINFO_EXTENSION)); }
function tf_graph(string $path, string $tok): array
{
    try { return uc_ms_graph('GET', $path, $tok); }
    catch (Throwable $e) {
        $c = preg_match('/^Microsoft (\d+)/', $e->getMessage(), $k) ? (int)$k[1] : 0; error_log('ms_files ' . $c); // الرقم فقط، بلا أسماء ملفات
        if ($c === 403 || $c === 401) throw new RuntimeException(t('لا يسمح لك صاحب هذا الملف بفتحه.')); if ($c === 404) throw new RuntimeException(t('لم نجد الملف. ربما نُقل أو حُذف.'));
        if ($c === 429) throw new RuntimeException(t('وصلت إلى حد الطلبات لدى Microsoft. انتظر قليلًا ثم حاول مرة أخرى.')); throw new RuntimeException(t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.'));
    }
}
/** نسخة PDF من ملف Office يصنعها Microsoft: يعيد رابطها المؤقت */
function tf_pdf(string $drive, string $id, string $tok): string
{
    $loc = ''; $ch = net_curl_init('https://graph.microsoft.com/v1.0' . ($path = '/drives/' . rawurlencode($drive) . '/items/' . rawurlencode($id) . '/content?format=pdf'));
    curl_setopt_array($ch, [CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 40, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok], CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$loc) { if (stripos($h, 'location:') === 0) $loc = trim(substr($h, 9)); return strlen($h); }, CURLOPT_WRITEFUNCTION => function ($c, $d) { return strlen($d); }]);
    curl_exec($ch); curl_close($ch); return $loc;
}
/** mode: v عرض، d تنزيل، th صورة مصغّرة */
function tf_send(int $uid, string $u, string $mode): void
{
    if (($u = tf_url($u)) === '') throw new RuntimeException(t('طلب غير صحيح.')); $tok = tf_access($uid);
    $x = tf_graph('/shares/u!' . rtrim(strtr(base64_encode($u), '+/', '-_'), '=') . '/driveItem' . ($mode === 'th' ? '?$expand=thumbnails' : ''), $tok);
    if (!isset($x['file'])) throw new RuntimeException(t('هذا مجلد وليس ملفًا.')); $n = (string)($x['name'] ?? ''); $sz = (int)($x['size'] ?? 0); $src = (string)($x['@microsoft.graph.downloadUrl'] ?? ''); $tmp = '';
    $ofc = $mode === 'v' && in_array(tf_ext($n), TF_OFFICE, true);
    if ($mode === 'th') { $h = (string)($x['thumbnails'][0]['large']['url'] ?? ''); if ($h !== '') try { $tmp = od_pull($h, null); } catch (RuntimeException $e) {} }
    if ($ofc) { $src = tf_pdf((string)($x['parentReference']['driveId'] ?? ''), (string)($x['id'] ?? ''), $tok); if ($src === '') throw new RuntimeException(t('لا يمكن عرض هذا الملف هنا. نزّله لفتحه.')); }
    if ($tmp === '') { if (!$ofc && $sz > OD_MAX) throw new RuntimeException(t('الملف أكبر من %s.', "\u{2066}" . media_fmt_size(OD_MAX) . "\u{2069}")); $tmp = od_pull($src, $ofc ? null : $sz); }
    $ty = strtolower((string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp)); $ok = preg_match('~^(image/(png|jpeg|gif|webp)|application/pdf|(video|audio)/[a-z0-9.+-]+)$~', $ty) ? $ty : (strpos($ty, 'text/') === 0 || $ty === 'application/json' ? 'text/plain; charset=utf-8' : 'application/octet-stream');
    if ($mode === 'th' && strpos($ok, 'image/') !== 0) { @unlink($tmp); throw new RuntimeException(t('لا صورة لهذا الملف.')); }
    while (ob_get_level() > 0) @ob_end_clean();
    header('Content-Type: ' . ($mode === 'd' ? 'application/octet-stream' : $ok)); header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: default-src 'none'; frame-ancestors 'self'"); if ($mode !== 'th') header('Content-Disposition: attachment'); else { header_remove('Pragma'); header('Cache-Control: private, max-age=3600'); }
    header('Content-Length: ' . filesize($tmp)); readfile($tmp); @unlink($tmp);
}
/** صورة منشورة على موقع عام (GIF مثلًا). تمر من خادمنا فلا يعرف الموقع جهاز العضو */
function tf_web(string $u): void
{
    if (stripos($u, 'https://') !== 0 || strlen($u) > 3000) throw new RuntimeException(t('طلب غير صحيح.')); $r = safe_fetch($u, ['max' => 12 * 1048576, 'timeout' => 15]); $b = (string)($r['body'] ?? '');
    $ty = $b === '' ? '' : (string)((@getimagesizefromstring($b) ?: [])['mime'] ?? ''); if (!in_array($ty, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) throw new RuntimeException(t('تعذّر عرض الصورة.'));
    header_remove('Pragma'); header('Content-Type: ' . $ty); header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: default-src 'none'"); header('Cache-Control: private, max-age=86400'); header('Content-Length: ' . strlen($b)); echo $b;
}
/** صور نص الرسالة: h محفوظة مع الرسالة، f ملف في SharePoint، g موقع معروف للصور المتحركة، w موقع آخر يُعرض بضغطة */
function tf_imgs(string $b): array
{
    $h = []; $o = []; if (!preg_match_all('/<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', $b, $k)) return [[], []];
    foreach (array_slice($k[0], 0, 30) as $g) {
        if (!preg_match('/\bsrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $g, $s)) continue; $u = html_entity_decode(trim($s[1] !== '' ? $s[1] : ($s[2] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (preg_match('~/hostedContents/([^/?#]{1,3000})/(?:\$|%24)value~i', $u, $x) && preg_match('/^[A-Za-z0-9_=+-]+$/', $x = rawurldecode($x[1]))) { $h[$x] = 1; continue; }
        if (stripos($u, 'https://') !== 0 || strlen($u) > 3000) continue; $d = strtolower((string)parse_url($u, PHP_URL_HOST));
        $o[$u] = tf_url($u) !== '' ? 'f' : (preg_match('/(^|\.)(giphy\.com|tenor\.com|teams\.cdn\.office\.net|static\.microsoft)$/', $d) ? 'g' : 'w');
    }
    $l = []; foreach ($o as $u => $t) $l[] = ['t' => $t, 'u' => (string)$u]; return [array_slice(array_map('strval', array_keys($h)), 0, 10), array_slice($l, 0, 10)];
}
/** نص بطاقة تطبيق وروابطها. لا أزرار تنفّذ شيئًا */
function tf_card(string $type, $c): array
{
    $j = is_array($c) ? $c : (json_decode((string)$c, true) ?: []); $x = []; $l = []; $im = []; $n = 0;
    $s = function ($v) use (&$x) { $v = is_string($v) ? trim(tm_plain($v)) : ''; if ($v !== '') $x[] = $v; };
    $lk = function ($n, $u) use (&$l) { if (is_string($u) && stripos($u, 'https://') === 0 && strlen($u) <= 2000) $l[] = ['n' => mb_substr(is_string($n) ? trim($n) : '', 0, 80) ?: (string)parse_url($u, PHP_URL_HOST), 'u' => $u]; };
    $pic = function ($u) use (&$im) { if (is_string($u) && stripos($u, 'https://') === 0 && strlen($u) <= 3000) $im[] = ['t' => tf_url($u) !== '' ? 'f' : 'w', 'u' => $u]; };
    if (stripos($type, 'codesnippet') !== false) return ['x' => mb_substr(is_string($c) && !$j ? $c : (string)($j['content'] ?? ''), 0, 4000), 'l' => [], 'im' => [], 'cd' => 1];
    foreach (['title', 'subtitle', 'summary', 'text'] as $k) if (is_string($j[$k] ?? null) && !($k === 'summary' && isset($j['title']))) $s($j[$k]);
    $walk = function ($a, int $d) use (&$walk, &$n, $s, $pic, $lk) {
        if (!is_array($a) || $d > 8 || $n++ > 300) return; if (($a['isVisible'] ?? true) === false) return; $t = (string)(is_string($a['type'] ?? null) ? $a['type'] : '');
        if ($t === 'TextBlock' || $t === 'TextRun') $s($a['text'] ?? ''); if ($t === 'Image') $pic($a['url'] ?? ''); if ($t === 'FactSet') foreach ((array)($a['facts'] ?? []) as $f) if (is_array($f)) $s((is_string($f['title'] ?? null) ? $f['title'] : '') . ': ' . (is_string($f['value'] ?? null) ? $f['value'] : ''));
        if ($t === 'Action.OpenUrl') $lk($a['title'] ?? '', $a['url'] ?? ''); foreach (['body', 'items', 'columns', 'inlines', 'images', 'rows', 'cells', 'actions'] as $k) if (is_array($a[$k] ?? null)) foreach ($a[$k] as $q) $walk($q, $d + 1);
    };
    if (isset($j['body']) || isset($j['actions'])) $walk($j, 0);
    foreach ((array)($j['sections'] ?? []) as $q) if (is_array($q)) { foreach (['activityTitle', 'activitySubtitle', 'activityText', 'title', 'text'] as $k) $s($q[$k] ?? ''); foreach ((array)($q['facts'] ?? []) as $f) if (is_array($f)) $s((is_string($f['name'] ?? null) ? $f['name'] : '') . ': ' . (is_string($f['value'] ?? null) ? $f['value'] : '')); }
    foreach ((array)($j['images'] ?? []) as $q) if (is_array($q)) $pic($q['url'] ?? ''); foreach ((array)($j['buttons'] ?? []) as $q) if (is_array($q) && ($q['type'] ?? '') === 'openUrl') $lk($q['title'] ?? '', $q['value'] ?? '');
    foreach ((array)($j['potentialAction'] ?? []) as $q) if (is_array($q)) $lk($q['name'] ?? '', $q['targets'][0]['uri'] ?? '');
    return ['x' => mb_substr(implode("\n", $x), 0, 4000), 'l' => array_slice($l, 0, 6), 'im' => array_slice($im, 0, 4)];
}
