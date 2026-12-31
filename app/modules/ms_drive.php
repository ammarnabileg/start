<?php
/** OneDrive: ملفات العضو من حسابه، في المكتبة ومرفقات البريد. الكتابة في ms_drive_edit.php. لا يُحفظ أي ملف أو اسم ملف في المنصة */
const OD_PERMS = ['User.Read', 'Files.Read'];
const OD_MAX = 25 * 1024 * 1024;
const OD_ID = '/^[A-Za-z0-9!._\-]{5,200}$/';
const OD_WRITE = 'Files.ReadWrite';
function od_scope(bool $rw = false): string { return 'offline_access openid email ' . implode(' ', $rw ? ['User.Read', OD_WRITE] : OD_PERMS); }
function od_get(int $uid): ?array { $m = json_decode((string)decrypt_secret((string)setting('uc_od_' . $uid, '')), true); return is_array($m) && !empty($m['refresh']) ? $m : null; }
function od_put(int $uid, array $m): void { save_setting('uc_od_' . $uid, encrypt_secret(json_encode($m, JSON_UNESCAPED_UNICODE))); }
function od_forget(int $uid): void { db()->prepare('DELETE FROM settings WHERE name = ?')->execute(['uc_od_' . $uid]); if (isset($GLOBALS['__settings'])) unset($GLOBALS['__settings']['uc_od_' . $uid]); }
function od_show(int $uid): bool { return $uid > 0 && empty($_SESSION['impersonator']) && can('drive.use') && (od_get($uid) || od_ws($uid) > 0); }
function od_ws(int $uid): int { return ms_home($uid, (int)(od_get($uid)['ws'] ?? 0)); }
/** الشركة التي يُستعمل تكاملها: التي رُبطت منها الميزة، ثم المفتوحة الآن، ثم التي رُبط منها بريد العضو. 0 = لا يوجد. الحساب شخصي فلا يتوقف على الشركة المفتوحة */
function ms_home(int $uid, int $first = 0): int
{
    $c = [$first, (int)ws('id')]; foreach (mc_boxes($uid) as $x) $c[] = (int)($x['ws'] ?? 0);
    foreach (array_unique($c) as $w) if ($w > 0 && uc_ms_ready($w)) return $w;
    return 0;
}

/** إعدادات ونصوص فولدر OneDrive في المتصفح. null = لا يظهر */
function od_ui(int $uid): ?array
{
    if (!od_show($uid)) return null;
    return od_ui_edit($uid) + ['on' => (bool)od_get($uid), 'hid' => t('لم نعرض %s من العناصر: ملفات شاركها معك غيرك أو دفاتر OneNote. افتحها من OneDrive.'), 'u' => url('ms_drive'), 'mx' => OD_MAX, 'ask' => t('اعرض ملفاتك في OneDrive من هنا. نطلب إذن قراءة ملفاتك وتعديلها، ولا يتغير شيء إلا بأمر منك. لا يراها غيرك إلا ما تضيفه إلى المكتبة أو ترسله.'), 'go' => t('ربط OneDrive'), 'wait' => t('أكمل الموافقة في نافذة Microsoft، ثم ارجع إلى هنا.'), 'bad' => t('لم يكتمل ربط OneDrive. حاول مرة أخرى، أو اطلب موافقة مسؤول Microsoft 365.'), 'pop' => t('منع المتصفح نافذة Microsoft. اسمح بالنوافذ المنبثقة لهذا الموقع ثم حاول مرة أخرى.'), 'find' => t('ابحث في OneDrive'), 'none' => t('لا توجد ملفات هنا.'), 'nof' => t('لا توجد ملفات بهذا الاسم.'), 'items' => t('عدد العناصر: %s'), 'att' => t('إرفاق المحدد: %s'), 'lib' => t('إضافة إلى المكتبة: %s'), 'added' => t('أُضيفت إلى المكتبة: %s'), 'max' => t('اختر 20 ملفًا على الأكثر في المرة الواحدة.'), 'dl' => t('جارٍ التنزيل… %1$s من %2$s'), 'big' => t('أكبر من %s', "\u{2066}" . media_fmt_size(OD_MAX) . "\u{2069}"), 'typ' => t('نوع غير مدعوم'), 'off' => t('إلغاء الربط'), 'offq' => t('هل تريد إلغاء ربط OneDrive؟ لا يتأثر بريدك ولا ملفاتك.'), 'note' => t('ملفاتك في OneDrive لا يراها غيرك. ما تضيفه إلى المكتبة يراه أعضاء شركتك.'), 'close' => t('إغلاق')];
}

/** تسجيل دخول Microsoft بصلاحية قراءة الملفات وحدها. ربط البريد لا يتغير */
function od_auth_url(int $uid, string $hint = '', bool $rw = true, int $wid = 0): string
{
    uc_ms_auth_url($uid); $_SESSION['ms_od'] = $rw ? 'rw' : 'ro'; $c = uc_ms_cfg($wid ?: null); if ($wid) $_SESSION['ms_oauth_ws'] = $wid;
    return 'https://login.microsoftonline.com/' . rawurlencode($c['tenant']) . '/oauth2/v2.0/authorize?' . http_build_query(['client_id' => $c['id'], 'response_type' => 'code', 'redirect_uri' => uc_ms_redirect(), 'response_mode' => 'query', 'scope' => od_scope($rw), 'state' => $_SESSION['ms_oauth_state']] + ($hint !== '' ? ['login_hint' => $hint] : ['prompt' => 'select_account']));
}
function od_save(int $uid, array $tok, int $wid, string $refresh = ''): void
{
    $have = array_map(function ($x) { return (string)preg_replace('#^https://graph\.microsoft\.com/#', '', $x); }, preg_split('/\s+/', mb_strtolower((string)($tok['scope'] ?? ''))));
    if (!array_filter($have, function ($x) { return strpos($x, 'files.read') === 0; })) throw new MailException(t('لم تمنح Microsoft صلاحية قراءة ملفات OneDrive. أعد الربط ووافق على الصلاحية.'));
    $me = sess_free(function () use ($tok) { return uc_ms_graph('GET', '/me?$select=id,mail,userPrincipalName', $tok['access_token']); }); $em = mb_strtolower((string)($me['mail'] ?? $me['userPrincipalName'] ?? '')); $rw = (bool)array_filter($have, function ($x) { return strpos($x, 'files.readwrite') === 0; });
    if (!$rw && od_rw($o = od_get($uid)) && $o['email'] === $em) return; // «تفعيل كل المزايا» يطلب القراءة وحدها، فلا يُلغي إذن التعديل السابق
    od_put($uid, ['rw' => $rw, 'ws' => $wid, 'email' => $em, 'access' => $tok['access_token'], 'refresh' => (string)($tok['refresh_token'] ?? $refresh), 'exp' => time() + (int)($tok['expires_in'] ?? 3600) - 120]);
    log_activity('account.drive_on', 'Microsoft OneDrive');
}
/** '' = تم الربط بموافقة سابقة، وإلا رابط Microsoft الذي يجب فتحه */
function od_on(int $uid, bool $rw = true): string
{
    $w = od_ws($uid); if (!$w) throw new MailException(t('لم تفعّل شركتك تكامل Microsoft بعد.'));
    $b = null; $o = od_get($uid); if ($o && (int)$o['ws'] === $w) $b = $o; else foreach (mc_boxes($uid) as $x) if ((int)($x['ws'] ?? 0) === $w) { $b = $x; break; }
    if ($b) try { $tk = sess_free(function () use ($b, $rw) { return uc_ms_token(['grant_type' => 'refresh_token', 'refresh_token' => $b['refresh'], 'scope' => od_scope($rw)], (int)$b['ws']); }); od_save($uid, $tk, (int)$b['ws'], (string)$b['refresh']); if (!$rw || od_rw(od_get($uid))) return ''; } catch (Throwable $e) {}
    return od_auth_url($uid, (string)($b['email'] ?? $o['email'] ?? ''), $rw, $w);
}
function od_access(int $uid): string
{
    $m = od_get($uid); if (!$m) throw new RuntimeException(t('اربط OneDrive أولًا.'), 401);
    if ((int)$m['exp'] > time()) return $m['access'];
    try { $t = uc_ms_token(['grant_type' => 'refresh_token', 'refresh_token' => $m['refresh'], 'scope' => od_scope(od_rw($m))], (int)$m['ws']); }
    catch (Throwable $e) { if (($w = uc_ms_why($e)) !== '') throw new RuntimeException($w); if (preg_match('/invalid_grant|AADSTS(50|65|70)/', $e->getMessage())) throw new RuntimeException(t('انتهى ربط OneDrive. اربطه من جديد.'), 401); throw new RuntimeException(t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.')); }
    unset($GLOBALS['__settings']); if (!od_get($uid)) throw new RuntimeException(t('اربط OneDrive أولًا.'), 401); // أُلغي الربط أثناء التجديد
    $m['access'] = $t['access_token']; $m['refresh'] = $t['refresh_token'] ?? $m['refresh']; $m['exp'] = time() + (int)($t['expires_in'] ?? 3600) - 120; od_put($uid, $m); return $m['access'];
}
function od_api(int $uid, string $path): array
{
    $tok = od_access($uid);
    try { return uc_ms_graph('GET', $path, $tok); }
    catch (Throwable $e) {
        $st = preg_match('/^Microsoft (\d+)/', $e->getMessage(), $x) ? (int)$x[1] : 0; error_log('ms_drive ' . $st); throw od_fail($st); // الرقم فقط، بلا أسماء ملفات
    }
}
function od_fail(int $st): RuntimeException
{
    if ($st === 401) return new RuntimeException(t('انتهى ربط OneDrive. اربطه من جديد.'), 401);
    if ($st === 403) return new RuntimeException(t('رفضت Microsoft فتح OneDrive لهذا الحساب. تأكد أن رخصته تشمل OneDrive.'));
    if ($st === 404) return new RuntimeException(t('لم نجد الملف أو المجلد. ربما نُقل أو حُذف، أو لم يُفتح OneDrive لهذا الحساب بعد.'));
    if ($st === 429) return new RuntimeException(t('وصلت إلى حد الطلبات لدى Microsoft. انتظر قليلًا ثم حاول مرة أخرى.'));
    return new RuntimeException(t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.'));
}
function od_list(int $uid, string $id, string $q, string $skip, bool $th = false): array
{
    if ($id !== '' && !preg_match(OD_ID, $id)) throw new RuntimeException(t('طلب غير صحيح.')); if ($skip !== '' && !preg_match('/^[A-Za-z0-9_\-.~%+\/=!]{1,3000}$/', $skip)) throw new RuntimeException(t('طلب غير صحيح.'));
    $q = mb_substr(trim((string)preg_replace('/[\x00-\x1f]+/u', ' ', $q)), 0, 80); $root = $id === '' ? '/me/drive/root' : '/me/drive/items/' . rawurlencode($id);
    $path = $q !== '' ? '/me/drive/root/search(q=\'' . rawurlencode(str_replace("'", "''", $q)) . '\')?$top=60' : $root . '/children?$top=100&$orderby=name';
    $j = od_api($uid, $path . '&$select=id,name,size,file,folder,remoteItem,lastModifiedDateTime,parentReference,webUrl' . ($th && $q === '' ? '&$expand=thumbnails($select=medium)' : '') . ($skip !== '' ? '&$skiptoken=' . rawurlencode($skip) : '')); $o = []; $hid = 0;
    foreach ((array)($j['value'] ?? []) as $x) { if (!empty($x['remoteItem']) || (!isset($x['file']) && !isset($x['folder']))) { $hid++; continue; } // ملفات مشاركة من حساب آخر ودفاتر OneNote لا تُنزَّل بهذه الصلاحية
        $o[] = ['i' => (string)$x['id'], 'n' => (string)$x['name'], 'd' => isset($x['folder']), 'c' => (int)($x['folder']['childCount'] ?? 0), 's' => (int)($x['size'] ?? 0), 'm' => (string)($x['file']['mimeType'] ?? ''), 'p' => (string)($x['parentReference']['id'] ?? ''), 'w' => stripos((string)($x['webUrl'] ?? ''), 'https://') === 0 ? (string)$x['webUrl'] : '', 'h' => od_host($hu = (string)($x['thumbnails'][0]['medium']['url'] ?? '')) ? $hu : '', 'ts' => (int)strtotime((string)($x['lastModifiedDateTime'] ?? '')), 't' => empty($x['lastModifiedDateTime']) ? '' : fmt_date((string)$x['lastModifiedDateTime'], 'd/m/Y')]; }
    usort($o, function ($a, $b) { return $b['d'] <=> $a['d']; });
    $nx = ''; if (preg_match('/[?&](?:\$|%24)skiptoken=([^&]+)/i', (string)($j['@odata.nextLink'] ?? ''), $m)) $nx = rawurldecode($m[1]);
    return ['items' => $o, 'skip' => $nx, 'hid' => $hid];
}
/** ينزّل الملف إلى ملف مؤقت بحد أقصى. المستدعي يحذفه. يعيد [المسار، الاسم] */
function od_fetch(int $uid, string $id): array
{
    if (!preg_match(OD_ID, $id)) throw new RuntimeException(t('طلب غير صحيح.')); $big = t('الملف أكبر من %s.', "\u{2066}" . media_fmt_size(OD_MAX) . "\u{2069}");
    $x = od_api($uid, '/me/drive/items/' . rawurlencode($id)); if (empty($x['file'])) throw new RuntimeException(t('اختر ملفًا لا مجلدًا.')); if ((int)($x['size'] ?? 0) > OD_MAX) throw new RuntimeException($big);
    return [od_pull((string)($x['@microsoft.graph.downloadUrl'] ?? ''), isset($x['size']) ? (int)$x['size'] : null), (string)$x['name']];
}
/** تنزيل من رابط Microsoft المؤقت إلى ملف مؤقت. $sz: الحجم المتوقع إن عُرف */
function od_pull(string $u, ?int $sz): string
{
    $big = t('الملف أكبر من %s.', "\u{2066}" . media_fmt_size(OD_MAX) . "\u{2069}");
    if (!od_host($u)) { error_log('ms_drive host'); throw new RuntimeException(t('تعذّر تنزيل الملف من OneDrive. حاول مرة أخرى.')); }
    $tmp = (string)tempnam(sys_get_temp_dir(), 'od'); $f = fopen($tmp, 'wb'); $n = 0; $ch = net_curl_init($u); // الرابط مؤقت وموقّع، فلا نرسل معه رمز الدخول
    curl_setopt_array($ch, [CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 80, CURLOPT_WRITEFUNCTION => function ($c, $d) use ($f, &$n) { $n += strlen($d); return $n > OD_MAX ? 0 : (int)fwrite($f, $d); }]);
    $ok = curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); fclose($f); if ($n > OD_MAX) { @unlink($tmp); } if ($n > OD_MAX) throw new RuntimeException($big);
    if (!$ok || $st !== 200 || ($sz !== null && $n !== $sz)) { @unlink($tmp); error_log('ms_drive get ' . $st . ' ' . $n); throw new RuntimeException(t('تعذّر تنزيل الملف من OneDrive. حاول مرة أخرى.')); }
    return $tmp;
}
/** إلى متصفح العضو مباشرة، بلا حفظ */
function od_send(int $uid, string $id): void
{
    [$tmp] = od_fetch($uid, $id); while (ob_get_level() > 0) @ob_end_clean();
    header('Content-Type: application/octet-stream'); header('X-Content-Type-Options: nosniff'); header('Content-Disposition: attachment'); header('Content-Length: ' . filesize($tmp)); readfile($tmp); @unlink($tmp);
}
/** نسخة في مكتبة وسائط الشركة. النوع من محتوى الملف لا من اسمه */
function od_add(int $uid, int $wid, string $id): int
{
    [$tmp, $name] = od_fetch($uid, $id);
    try {
        $mime = (string)mime_content_type($tmp); $ty = media_types();
        if (in_array($mime, ['application/octet-stream', 'application/zip'], true) && preg_match('/\.(docx|xlsx|pptx)$/i', $name, $m)) $mime = (string)array_search(strtolower($m[1]), $ty, true);
        if (!isset($ty[$mime])) throw new RuntimeException(t('نوع هذا الملف غير مدعوم في المكتبة.'));
        $r = media_store_path($wid, $tmp, $name, $mime, ''); log_activity('media.upload', 'OneDrive'); return (int)$r['id'];
    } finally { @unlink($tmp); }
}
