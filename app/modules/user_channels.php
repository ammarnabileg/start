<?php
/** قنوات التواصل الشخصية لكل مستخدم: إيميله (SMTP) وواتسابه (Evolution API، جلسة لكل مستخدم) */

function uc_mail_presets(): array
{
    return [
        'gmail' => ['label' => 'Gmail / Google Workspace', 'host' => 'smtp.gmail.com', 'port' => 465, 'secure' => 'ssl', 'help' => t('فعّل التحقق بخطوتين في حساب Google، ثم أنشئ «كلمة مرور للتطبيقات» من myaccount.google.com/apppasswords والصقها هنا.'),
            'steps' => [t('افتح حساب Google ثم «الأمان»، وفعّل «التحقق بخطوتين» إن لم يكن مفعّلًا.'), t('افتح صفحة «كلمات مرور التطبيقات» من الزر أدناه.'), t('اكتب اسمًا للتطبيق مثل ungiz.com، ثم اضغط «إنشاء».'), t('انسخ الرمز المكوّن من 16 حرفًا والصقه في خانة كلمة المرور هنا، دون مسافات.')],
            'link' => 'https://myaccount.google.com/apppasswords', 'link_l' => t('افتح كلمات مرور التطبيقات في Google'),
            'note' => t('في حسابات Google Workspace: إن لم تظهر الصفحة فاطلب من مسؤول الحساب السماح بكلمات مرور التطبيقات.')],
        'outlook' => ['label' => 'Outlook / Microsoft 365', 'host' => 'smtp.office365.com', 'port' => 587, 'secure' => 'tls', 'help' => t('تعمل كلمة المرور مع بعض حسابات الشركات فقط. الأسهل تسجيل الدخول بحساب Microsoft.'),
            'steps' => [t('اكتب بريد شركتك وكلمة مروره المعتادة، ثم اضغط «اختبار وحفظ». إن نجح فقد انتهيت.'), t('إن ظهر خطأ: افتح مركز إدارة Microsoft 365 من الزر أدناه، أو اطلب ذلك من مسؤول البريد.'), t('اختر Users ثم Active users ثم اسمك، وافتح تبويب Mail ثم Manage email apps.'), t('فعّل Authenticated SMTP واحفظ، ثم انتظر دقائق وأعد «اختبار وحفظ» هنا.')],
            'link' => 'https://admin.microsoft.com/#/users', 'link_l' => t('افتح مركز إدارة Microsoft 365'), 'note' => t('حسابات Outlook وHotmail الشخصية لا تقبل الربط بكلمة المرور، وهذا قرار من Microsoft.')],
        'zoho' => ['label' => 'Zoho Mail', 'host' => 'smtp.zoho.com', 'port' => 465, 'secure' => 'ssl', 'help' => t('استخدم إيميلك وكلمة مرور تطبيق من إعدادات أمان Zoho.'),
            'steps' => [t('افتح حساب Zoho ثم «الأمان» ثم «كلمات مرور خاصة بالتطبيقات» من الزر أدناه.'), t('اضغط «إنشاء كلمة مرور جديدة» واكتب اسمًا مثل ungiz.com.'), t('انسخ كلمة المرور والصقها في خانة كلمة المرور هنا.')],
            'link' => 'https://accounts.zoho.com/home#security/app_password', 'link_l' => t('افتح كلمات مرور التطبيقات في Zoho'),
            'note' => t('إن كان حسابك على مركز بيانات آخر (مثل zoho.sa أو zoho.eu) فغيّر الخادم من «إعدادات متقدمة».')],
        'custom' => ['label' => t('خادم آخر (SMTP)'), 'host' => '', 'port' => 587, 'secure' => 'tls', 'help' => t('اطلب بيانات SMTP من مسؤول البريد في شركتك.'),
            'steps' => [t('اطلب من مسؤول البريد في شركتك: عنوان خادم SMTP، والمنفذ، ونوع التشفير.'), t('افتح «إعدادات متقدمة» أسفل النموذج وأدخل هذه البيانات.'), t('اكتب بريدك وكلمة مروره، ثم اضغط «اختبار وحفظ».')], 'link' => '', 'link_l' => '', 'note' => ''],
    ];
}

/** عنوان IP عام لخادم بريد كتبه المستخدم، وإلا خطأ: لا يُستعمل النموذج لفحص شبكة الخادم الداخلية */
function uc_smtp_ip(string $host, int $port): string
{
    $bad = t('عنوان خادم البريد أو منفذه غير مقبول. استخدم خادمًا عامًا ومنفذًا من: 465 أو 587 أو 2525 أو 25.');
    $fx = getenv('UI_FIXTURES') && $host === '127.0.0.1';
    if (!$fx && (!in_array($port, [25, 465, 587, 2525], true) || !preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/i', $host))) throw new MailException($bad);
    if ($fx) return $host;
    $ips = @gethostbynamel($host) ?: [];
    if (!$ips) throw new MailException(t('لم نجد خادم البريد %s. راجع العنوان.', $host));
    foreach ($ips as $ip) if (!safe_fetch_public_ip($ip)) throw new MailException($bad);
    return $ips[0];
}

const UC_MAX = 5; // أقصى عدد من صناديق البريد أو أرقام واتساب للمستخدم الواحد
/** صناديق الشركة المشتركة تُحفظ بالدوال نفسها تحت رقم سالب (‎-رقم الشركة)، فلا تختلط بصناديق الأعضاء الشخصية */
function uc_shared_id(int $wid): int { return -$wid; }
/** كل صناديق المستخدم، والرئيسي أولًا. الرئيسي محفوظ في uc_mail_{uid} والبقية في uc_mails_{uid} */
function uc_mail_all(int $uid): array
{
    $ok = function ($j) { return is_array($j) && (!empty($j['host']) || ($j['type'] ?? '') === 'ms'); };
    $m = json_decode((string)decrypt_secret((string)setting('uc_mail_' . $uid, '')), true); $r = json_decode((string)decrypt_secret((string)setting('uc_mails_' . $uid, '')), true);
    return array_values(array_filter(array_merge([$m], is_array($r) ? $r : []), $ok));
}
/** بصمة عنوان الصندوق: تُحفظ مع طلب التسعير بدل العنوان نفسه */
function uc_mail_key(string $em): string { return substr(sha1(mb_strtolower(trim($em))), 0, 12); }
/** $which: عنوان الصندوق أو بصمته. فارغ = الرئيسي */
function uc_mail_get(int $uid, string $which = ''): ?array
{
    $all = uc_mail_all($uid); if ($which === '') return $all[0] ?? null;
    foreach ($all as $m) if (strcasecmp((string)($m['email'] ?? ''), $which) === 0 || uc_mail_key((string)($m['email'] ?? '')) === $which) return $m;
    return null;
}
/** تعديل القائمة تحت قفل، بقراءة جديدة: $fn يعيد القائمة الجديدة والرئيسي أولها */
function uc_mail_edit(int $uid, callable $fn): array
{
    ai_lock('uc_mail', $uid, 5);
    try {
        unset($GLOBALS['__settings']); $old = uc_mail_all($uid); $new = array_values($fn($old));
        if ($old && $new && strcasecmp((string)$old[0]['email'], (string)$new[0]['email']) !== 0 && (string)setting('uc_mail0_' . $uid, '') === '') save_setting('uc_mail0_' . $uid, uc_mail_key((string)$old[0]['email'])); // طلبات أُرسلت قبل تعدد الصناديق تبقى ردودها في الصندوق القديم
        save_setting('uc_mail_' . $uid, $new ? encrypt_secret(json_encode($new[0], JSON_UNESCAPED_UNICODE)) : '');
        save_setting('uc_mails_' . $uid, count($new) > 1 ? encrypt_secret(json_encode(array_slice($new, 1), JSON_UNESCAPED_UNICODE)) : '');
    } finally { ai_unlock('uc_mail', $uid); }
    if ($uid > 0 && count($new) < count($old)) try { mg_keep($uid, array_column($new, 'email')); } catch (Throwable $e) { error_log('mg_keep: ' . $e->getMessage()); } // إذن إدارة البريد يُلغى مع ربطه
    return $new;
}
/** حفظ صندوق: يحل محل $was إن عُدّل، أو محل العنوان نفسه، وإلا يُضاف */
function uc_mail_put(int $uid, array $m, string $was = ''): void
{
    uc_mail_edit($uid, function ($l) use ($m, $was, $uid) {
        $at = -1; foreach ($l as $i => $x) if (strcasecmp((string)$x['email'], $was !== '' ? $was : (string)$m['email']) === 0) $at = $i;
        $max = $uid < 0 ? 20 : UC_MAX; if ($at < 0 && count($l) >= $max) throw new RuntimeException(t('يمكنك ربط %s كحد أقصى. ألغِ ربط أحدها أولًا.', $max));
        if ($at < 0) $l[] = $m; else $l[$at] = $m;
        foreach ($l as $i => $x) if ($i !== ($at < 0 ? count($l) - 1 : $at) && strcasecmp((string)$x['email'], (string)$m['email']) === 0) unset($l[$i]);
        return $l;
    });
}
function uc_mail_main(int $uid, string $em): bool
{
    $hit = false; uc_mail_edit($uid, function ($l) use ($em, &$hit) { foreach ($l as $i => $x) if (strcasecmp((string)$x['email'], $em) === 0) { unset($l[$i]); array_unshift($l, $x); $hit = true; break; } return $l; }); return $hit;
}
function uc_mail_rm(int $uid, string $em): bool
{
    $hit = false; uc_mail_edit($uid, function ($l) use ($em, &$hit) { return array_filter($l, function ($x) use ($em, &$hit) { $k = strcasecmp((string)$x['email'], $em) !== 0; if (!$k) $hit = true; return $k; }); }); if ($hit) try { db()->prepare('DELETE FROM mail_marks WHERE box_id = ? AND box = ?')->execute([$uid, $em]); } catch (Throwable $e) { error_log('mail_marks rm: ' . $e->getMessage()); } if ($hit && function_exists('mc_get') && strcasecmp((string)(mc_get($uid)['email'] ?? ''), $em) === 0) mc_forget($uid); /* Copilot يعمل بربط هذا الحساب نفسه */ return $hit;
}

/* ---------- Microsoft 365 (OAuth + Graph) ---------- */
/** بيانات تطبيق Microsoft الخاص بالشركة (التكاملات ← Microsoft). $wid فارغ = الشركة المفتوحة */
function uc_ms_cfg(?int $wid = null): array
{
    $c = connector('microsoft', $wid)['credentials'] ?? [];
    return ['id' => trim((string)($c['client_id'] ?? '')), 'secret' => (string)($c['client_secret'] ?? ''), 'tenant' => trim((string)($c['tenant'] ?? ''))];
}
function uc_ms_ready(?int $wid = null): bool { $c = uc_ms_cfg($wid); return $c['id'] !== '' && $c['secret'] !== '' && $c['tenant'] !== ''; }
/** اختبار حقيقي لبيانات التطبيق: يطلب رمزًا باسم التطبيق نفسه، ولا يقرأ أي بريد */
function uc_ms_test(array $c): string
{
    $id = trim((string)($c['client_id'] ?? '')); $tn = trim((string)($c['tenant'] ?? '')); $g = '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i';
    if (!preg_match($g, $id)) $GLOBALS['conn_bad_field'] = 'client_id'; elseif (!preg_match($g, $tn) && !preg_match('/^[a-z0-9][a-z0-9.-]*\.[a-z]{2,}$/i', $tn)) $GLOBALS['conn_bad_field'] = 'tenant';
    if (!preg_match($g, $id)) throw new MailException(t('معرّف التطبيق غير صحيح. انسخ Application (client) ID من صفحة Overview.'));
    if (!preg_match($g, $tn) && !preg_match('/^[a-z0-9][a-z0-9.-]*\.[a-z]{2,}$/i', $tn)) throw new MailException(t('معرّف المؤسسة غير صحيح. انسخ Directory (tenant) ID من صفحة Overview.'));
    $ch = net_curl_init('https://login.microsoftonline.com/' . rawurlencode($tn) . '/oauth2/v2.0/token');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'client_credentials', 'client_id' => $id, 'client_secret' => (string)($c['client_secret'] ?? ''), 'scope' => 'https://graph.microsoft.com/.default'])]);
    $raw = curl_exec($ch); curl_close($ch); if ($raw === false) throw new MailException(t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.'));
    $j = json_decode((string)$raw, true) ?: []; if (!empty($j['access_token'])) return t('بيانات التطبيق صحيحة');
    $d = (string)($j['error_description'] ?? '');
    foreach (['AADSTS7000215' => t('الرمز السري غير صحيح. انسخ خانة Value وليس Secret ID.'), 'AADSTS7000222' => t('انتهت صلاحية الرمز السري. أنشئ رمزًا جديدًا.'), 'AADSTS700016' => t('رقم المؤسسة صحيح، لكن لا يوجد فيها تطبيق بهذا الرقم. افتح تطبيقك، ومن صفحة Overview انسخ Application (client) ID وليس Object ID.'), 'AADSTS90002' => t('لا توجد مؤسسة بهذا الرقم. انسخ Directory (tenant) ID من صفحة Overview.')] as $k => $m) if (strpos($d, $k) !== false && ($GLOBALS['conn_bad_field'] = ['AADSTS700016' => 'client_id', 'AADSTS90002' => 'tenant'][$k] ?? 'client_secret')) throw new MailException($m);
    throw new MailException(mb_substr((string)strtok($d !== '' ? $d : (string)($j['error'] ?? 'unknown'), "\r\n"), 0, 200));
}
/** عنوان الرجوع المسجّل عند Microsoft: ثابت مهما تغيّر شكل الروابط، ويجب أن يطابق المسجّل حرفيًّا */
function uc_ms_redirect(): string { return base_url() . '/ms_oauth'; }
const UC_MS_VIA = 'offline_access openid email User.Read Mail.Send Mail.Read Mail.Read.Shared Mail.Send.Shared';
/** مسار الصندوق في Graph: بريد صاحب الجلسة نفسه، أو Shared mailbox يُفتح بصلاحيته */
function uc_ms_root(?array $m): string { return !empty($m['via']) ? '/users/' . rawurlencode((string)$m['email']) : '/me'; }
/** Microsoft تشترط ذكر المرسل صراحةً عند الإرسال باسم صندوق آخر */
function uc_ms_from(?array $m): array { return !empty($m['via']) ? ['from' => ['emailAddress' => ['address' => (string)$m['email']]]] : []; }
/** $share: الصندوق الذي سيُسجَّل الدخول به يصبح مشتركًا لكل أعضاء الشركة المفتوحة */
function uc_ms_auth_url(int $uid, bool $share = false, string $via = ''): string
{
    unset($_SESSION['ms_all'], $_SESSION['ms_cop'], $_SESSION['ms_tm'], $_SESSION['ms_od'], $_SESSION['ms_mg']); $_SESSION['ms_oauth_via'] = $via; // عنوان Shared mailbox يُفتح بحساب عضو له صلاحية عليه
    $st = bin2hex(random_bytes(16)); $_SESSION['ms_oauth_share'] = $share ? 1 : 0; $_SESSION['ms_oauth_state'] = $st; $_SESSION['ms_oauth_uid'] = $uid; $_SESSION['ms_oauth_ws'] = (int)ws('id'); $c = uc_ms_cfg();
    return 'https://login.microsoftonline.com/' . rawurlencode($c['tenant']) . '/oauth2/v2.0/authorize?' . http_build_query(['client_id' => $c['id'], 'response_type' => 'code', 'redirect_uri' => uc_ms_redirect(),
        'response_mode' => 'query', 'scope' => $via !== '' ? UC_MS_VIA : 'offline_access openid email User.Read Mail.Send Mail.Read', 'state' => $st, 'prompt' => 'select_account']);
}
/** خطأ في تطبيق الشركة نفسه (السر أو المعرّف)، لا في ربط العضو. '' = ليس كذلك */
function uc_ms_why(Throwable $e): string { return preg_match('/invalid_client|AADSTS(7000215|7000222|700016|50011)\b/', $e->getMessage()) ? t('تكامل Microsoft في شركتك يحتاج إلى تحديث بياناته من «التكاملات». لا حاجة إلى إعادة ربط حسابك.') : ''; }
function uc_ms_token(array $post, ?int $wid = null): array
{
    $c = uc_ms_cfg($wid); if ($c['id'] === '' || $c['tenant'] === '') throw new MailException(t('ألغت الشركة تكامل Microsoft الذي رُبط به بريدك. أعد ربط بريدك من «حسابي».')); $ch = net_curl_init('https://login.microsoftonline.com/' . rawurlencode($c['tenant']) . '/oauth2/v2.0/token');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => (int)($GLOBALS['__ms_wait'] ?? 30), CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post + ['client_id' => $c['id'], 'client_secret' => $c['secret']] + (($post['grant_type'] ?? '') === 'refresh_token' ? [] : ['redirect_uri' => uc_ms_redirect(), 'scope' => 'offline_access openid email User.Read Mail.Send Mail.Read']))]); // التجديد يبقى على الصلاحيات الممنوحة عند الربط، وبلا عنوان الموقع: إرساله يُسقط كل ربط قائم إن تغيّر الدومين
    $j = json_decode((string)curl_exec($ch), true) ?: []; curl_close($ch);
    if (empty($j['access_token'])) throw new MailException(t('رفضت Microsoft الربط: %s', (string)($j['error_description'] ?? $j['error'] ?? 'unknown')));
    return $j;
}
/** رسالة خطأ تُعرض للمستخدم: رد Microsoft الخام يُسجَّل برقمه فقط ولا يُعرض */
function uc_ms_say(Throwable $e): string
{
    $m = $e->getMessage(); if (preg_match('/AADSTS\d+/', $m, $x)) { error_log('ms: ' . $x[0]); return uc_ms_why($e) ?: t('انتهى ربط بريدك مع Microsoft. أعد ربطه من «حسابي».'); } if (!preg_match('/^Microsoft (\d+)/', $m, $x)) return $m;
    error_log('ms: ' . $x[1]); $c = (int)$x[1];
    if ($c === 401 || $c === 403) return t('رفضت Microsoft هذا الإجراء على حسابك.');
    return $c === 429 ? t('طلبات كثيرة على Microsoft. انتظر دقيقة ثم حاول مرة أخرى.') : t('لم ترد Microsoft الآن. حاول مرة أخرى بعد قليل.');
}
function uc_ms_graph(string $method, string $path, string $tok, ?array $body = null): array
{
    $ch = net_curl_init('https://graph.microsoft.com/v1.0' . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => (int)($GLOBALS['__ms_wait'] ?? 30), CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Content-Type: application/json']]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    $raw = curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($st < 200 || $st >= 300) throw new MailException('Microsoft ' . $st . ': ' . mb_substr((string)$raw, 0, 200));
    return json_decode((string)$raw, true) ?: [];
}
function uc_ms_save(int $uid, array $tok, int $wid, string $via = ''): array
{
    $me = uc_ms_graph('GET', '/me', $tok['access_token']); $em = mb_strtolower((string)($me['mail'] ?? $me['userPrincipalName'] ?? ''));
    $m = ['type' => 'ms', 'ws' => $wid, 'email' => $em, 'name' => (string)($me['displayName'] ?? ''), 'access' => $tok['access_token'], 'refresh' => (string)($tok['refresh_token'] ?? ''), 'exp' => time() + (int)($tok['expires_in'] ?? 3600) - 120, 'scope' => (string)($tok['scope'] ?? '')];
    if ($via !== '' && strcasecmp($via, $em) !== 0) { // نتأكد أن الحساب يفتح الصندوق فعلًا قبل حفظه، دون قراءة أي رسالة
        $m['via'] = $em; $m['email'] = mb_strtolower($via); $m['name'] = '';
        try { uc_ms_graph('GET', uc_ms_root($m) . '/mailFolders/inbox?$select=id', $tok['access_token']); }
        catch (Throwable $e) {
            if (preg_match('/^Microsoft (400|403|404)/', $e->getMessage())) throw new MailException(t('الحساب %s لا يستطيع فتح %s. اطلب من مسؤول Microsoft 365 منحه صلاحيتي Read and manage وSend as على هذا الصندوق، ثم حاول بعد ساعة.', $em, $m['email']));
            throw new MailException(t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.'));
        }
    }
    uc_mail_put($uid, $m); return $m;
}
function uc_ms_access(int $uid, string $which = ''): string
{
    $m = uc_mail_get($uid, $which); if (!$m || ($m['type'] ?? '') !== 'ms') throw new MailException($uid < 0 ? t('لم يعد هذا البريد مشتركًا في شركتك.') : t('اربط إيميلك من «حسابي» أولًا.'));
    if ((int)$m['exp'] > time()) return $m['access'];
    $t = uc_ms_token(['grant_type' => 'refresh_token', 'refresh_token' => $m['refresh']], (int)($m['ws'] ?? 0)); if (empty($t['refresh_token'])) $t['refresh_token'] = $m['refresh'];
    $m['access'] = $t['access_token']; $m['refresh'] = $t['refresh_token']; $m['exp'] = time() + (int)($t['expires_in'] ?? 3600) - 120;
    uc_mail_edit($uid, function ($l) use ($m) { foreach ($l as $i => $x) if (strcasecmp((string)$x['email'], (string)$m['email']) === 0) $l[$i] = $m; return $l; }); return $m['access']; // يُحدَّث مكانه، ولا يعود إن أُلغي ربطه أثناء ذلك
}

function uc_mail_config(int $uid, string $which = ''): ?array
{
    $m = uc_mail_get($uid, $which); if (!$m || ($m['type'] ?? '') === 'ms') return null;
    return ['host' => $m['host'], 'port' => (int)$m['port'], 'secure' => $m['secure'], 'user' => $m['user'], 'pass' => $m['pass'], 'from' => $m['email'], 'from_name' => $m['name'] ?? '', 'scope' => 'user'];
}

/** إرسال من إيميل المستخدم الشخصي. $cc: قائمة إيميلات */
function uc_mail_send(int $uid, string $to, string $subject, string $html, array $cc = [], string $which = ''): void
{
    $mm = uc_mail_get($uid, $which);
    if ($mm && ($mm['type'] ?? '') === 'ms') { $ccl = array_values(array_filter(array_unique(array_map('trim', $cc)), function ($e) use ($to) { return filter_var($e, FILTER_VALIDATE_EMAIL) && strcasecmp($e, $to) !== 0; }));
        uc_ms_graph('POST', '/me/sendMail', uc_ms_access($uid, $which), ['message' => ['subject' => $subject, 'body' => ['contentType' => 'HTML', 'content' => $html], 'toRecipients' => [['emailAddress' => ['address' => $to]]],
            'ccRecipients' => array_map(function ($e) { return ['emailAddress' => ['address' => $e]]; }, $ccl)], 'saveToSentItems' => true]); return; }
    $c = uc_mail_config($uid, $which); if (!$c) throw new MailException(t('اربط إيميلك من «حسابي» أولًا.'));
    $enc = function ($s) { return '=?UTF-8?B?' . base64_encode($s) . '?='; };
    $cc = array_values(array_filter(array_unique(array_map('trim', $cc)), function ($e) use ($to) { return filter_var($e, FILTER_VALIDATE_EMAIL) && strcasecmp($e, $to) !== 0; }));
    $h = ['MIME-Version: 1.0', 'Content-Type: text/html; charset=UTF-8', 'Content-Transfer-Encoding: base64', 'From: ' . ($c['from_name'] !== '' ? $enc($c['from_name']) . ' ' : '') . '<' . $c['from'] . '>',
        'Date: ' . date('r'), 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($c['from'], '@') ?: '@local', 1) . '>', 'To: <' . $to . '>', 'Subject: ' . $enc($subject)];
    if ($cc) $h[] = 'Cc: ' . implode(', ', array_map(function ($e) { return '<' . $e . '>'; }, $cc));
    $body = chunk_split(base64_encode($html));
    foreach (array_merge([$to], $cc) as $r) smtp_send($c, $c['from'], $r, $h, $body);
}

/* ---------- واتساب شخصي ---------- */
function uc_wa_ready(): bool { return function_exists('wa_agent_cfg') && wa_agent_cfg()['url'] !== '' && decrypt_secret((string)setting('wa_evo_global', '')) !== ''; }
/** الخط: رقم المستخدم «12» لأول رقم، ثم «12_2» إلى «12_5» لبقية أرقامه. وأي نص آخر = اسم جلسة كما هو */
function uc_wa_instance($line): string { return preg_match('/^\d+(_[2-9])?$/', (string)$line) ? 'aipush_u' . $line : (string)$line; }
function uc_wa_slots(int $uid): array { $o = [(string)$uid]; for ($i = 2; $i <= UC_MAX; $i++) $o[] = $uid . '_' . $i; return $o; }
/** أرقام المستخدم المربوطة، والرئيسي أولًا: [['id' => الخط, 'number' => .., 'main' => bool]] */
function uc_wa_mine(int $uid): array
{
    $o = []; $main = (string)setting('uc_wa_main_' . $uid, '');
    foreach (uc_wa_slots($uid) as $s) if (($n = (string)setting('uc_wa_num_' . $s, '')) !== '') $o[] = ['id' => $s, 'number' => $n, 'main' => $s === $main];
    usort($o, function ($a, $b) { return $b['main'] <=> $a['main']; }); if ($o) $o[0]['main'] = true; return $o;
}
/** الخط المطلوب إن كان من أرقام هذا المستخدم، وإلا الرئيسي. '' = لا رقم مربوط */
function uc_wa_own_line(int $uid, $want = ''): string { $l = uc_wa_mine($uid); foreach ($l as $x) if (is_string($want) && $x['id'] === $want) return $x['id']; return $l[0]['id'] ?? ''; }

function uc_wa_api(string $method, string $path, ?array $body = null, ?string $key = null): array
{
    $url = rtrim((string)setting('wa_agent_url', ''), '/'); $key = $key ?? decrypt_secret((string)setting('wa_evo_global', ''));
    if ($url === '' || $key === '') throw new RuntimeException(t('ربط واتساب الشخصي غير مفعّل على المنصة بعد.'));
    $ch = net_curl_init($url . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => ['apikey: ' . $key, 'Content-Type: application/json']]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    $raw = curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); $GLOBALS['uc_wa_http'] = $st; // 0 = انقطع الاتصال ولا نعرف هل نُفّذ الطلب
    $d = json_decode((string)$raw, true);
    if ($st < 200 || $st >= 300) { error_log('uc_wa ' . $method . ' ' . $st); throw new RuntimeException($st === 0 ? t('خدمة واتساب لا ترد الآن. حاول بعد قليل.') : t('رفضت خدمة واتساب الطلب (%s). حاول مرة أخرى.', $st), $st); }
    return is_array($d) ? $d : [];
}

/** يبدأ الربط ويرجع صورة QR (base64) أو 'open' لو متصل */
function uc_wa_connect($uid): array
{
    $inst = uc_wa_instance($uid);
    try { $s = uc_wa_api('GET', '/instance/connectionState/' . $inst); if (($s['instance']['state'] ?? '') === 'open') return ['state' => 'open']; }
    catch (Throwable $e) { uc_wa_api('POST', '/instance/create', ['instanceName' => $inst, 'qrcode' => true, 'integration' => 'WHATSAPP-BAILEYS']); }
    $q = uc_wa_api('GET', '/instance/connect/' . $inst);
    return ['state' => 'qr', 'qr' => (string)($q['base64'] ?? ''), 'code' => (string)($q['pairingCode'] ?? '')];
}

function uc_wa_state($uid): array
{
    try { $s = uc_wa_api('GET', '/instance/connectionState/' . uc_wa_instance($uid)); $st = (string)($s['instance']['state'] ?? 'close'); }
    catch (Throwable $e) { return ['state' => 'none', 'gone' => (int)$e->getCode() === 404]; }
    $num = '';
    if ($st === 'open') { try { foreach (uc_wa_api('GET', '/instance/fetchInstances?instanceName=' . uc_wa_instance($uid)) as $i) { $num = preg_replace('/\D+/', '', (string)($i['ownerJid'] ?? $i['instance']['owner'] ?? '')); break; } } catch (Throwable $e) {} 
        if ($num !== '') save_setting('uc_wa_num_' . $uid, $num); }
    return ['state' => $st, 'number' => $num ?: (string)setting('uc_wa_num_' . $uid, '')];
}

/** يفصل الرقم فعليًا. 404 = الجلسة غير موجودة أصلًا، وأي خطأ آخر يعني أن الرقم ما زال مربوطًا فلا نقول إنه فُصل */
function uc_wa_disconnect($uid): void
{
    $inst = uc_wa_instance($uid);
    foreach (glob(sys_get_temp_dir() . '/ucm/ucm_' . $inst . '_*') ?: [] as $f) @unlink($f); // ملفات المحادثات الشخصية لا تبقى بعد فصل الرقم
    try { uc_wa_api('DELETE', '/instance/logout/' . $inst); } catch (Throwable $e) {}
    try { uc_wa_api('DELETE', '/instance/delete/' . $inst); } catch (Throwable $e) { if ((int)$e->getCode() !== 404) throw $e; }
    save_setting('uc_wa_num_' . $uid, ''); save_setting('uc_wa_lid_' . $uid, ''); save_setting('uc_wa_join_' . $uid, '');
}

function uc_wa_send($uid, string $phone, string $text): void
{
    $n = preg_replace('/\D+/', '', $phone); if (strlen($n) < 8 || strlen($n) > 15) throw new RuntimeException(t('رقم واتساب غير صحيح.'));
    if (trim($text) === '' || mb_strlen($text) > 4096) throw new RuntimeException(t('نص الرسالة فارغ أو أطول من %s حرف.', 4096));
    uc_wa_api('POST', '/message/sendText/' . uc_wa_instance($uid), ['number' => $n, 'text' => $text]);
}

/** صندوق صاحب الرقم: خطه وحده، دون جلب خطوط بقية المستخدمين. null = الخدمة لا ترد */
function uc_wa_my_line($uid): ?array
{
    if (!uc_wa_ready()) return null;
    $s = uc_wa_state($uid); if ($s['state'] === 'none' && empty($s['gone'])) return null; // «غير موجود» = يحتاج إعادة ربط، أما عدم الرد فعطل مؤقت
    return ['uid' => (string)$uid, 'inst' => uc_wa_instance($uid), 'name' => (string)(current_user()['name'] ?? ''), 'ws' => '', 'number' => (string)($s['number'] ?? ''), 'open' => $s['state'] === 'open'];
}
/** أنواع تُعرض داخل المتصفح بأمان. غيرها (HTML وSVG) يُنزَّل فقط: ملف من عميل لا يعمل كصفحة من المنصة */
function uc_wa_inline_mime(string $mime): bool
{
    return (bool)preg_match('~^(image/(jpeg|png|gif|webp)|video/(mp4|3gpp|webm)|audio/(ogg|mpeg|mp4|aac|amr|wav|webm|opus)|application/pdf)$~i', $mime);
}

/* ---------- صندوق مدير المنصة: واتسابات المستخدمين المربوطة ---------- */
function uc_wa_lines(): array
{
    if (!uc_wa_ready()) return [];
    try { $all = uc_wa_api('GET', '/instance/fetchInstances'); } catch (Throwable $e) { return []; }
    $out = [];
    foreach ($all as $i) { $n = (string)($i['name'] ?? $i['instance']['instanceName'] ?? ''); if (!preg_match('/^aipush_u((\d+)(?:_[2-9])?)$/', $n, $m)) continue;
        $st = (string)($i['connectionStatus'] ?? $i['instance']['status'] ?? ''); $uid = (int)$m[2]; $lid = $m[1];
        $u = db()->prepare('SELECT name, email FROM users WHERE id = ?'); $u->execute([$uid]); $u = $u->fetch() ?: ['name' => '#' . $uid, 'email' => ''];
        $w = db()->prepare('SELECT w.name FROM workspace_users m JOIN workspaces w ON w.id = m.workspace_id WHERE m.user_id = ? LIMIT 1'); try { $w->execute([$uid]); $wn = (string)$w->fetchColumn(); } catch (Throwable $e) { $wn = ''; }
        $out[] = ['uid' => $lid, 'inst' => $n, 'name' => $u['name'], 'ws' => $wn, 'number' => preg_replace('/\D+/', '', (string)($i['ownerJid'] ?? '')) ?: (string)setting('uc_wa_num_' . $lid, ''), 'open' => $st === 'open'];
    }
    return $out;
}

/** رقم الهاتف من معرّف واتساب: «2010…:12@s.whatsapp.net» و«2010…@c.us» = الرقم نفسه. '' للمجموعات والمعرّف المخفي */
function uc_wa_jid_phone(string $jid): string
{
    if (!preg_match('/^\+?(\d{6,15})(?::\d+)?@(?:s\.whatsapp\.net|c\.us)$/', $jid, $m)) return '';
    return $m[1];
}

/** كل الأرقام الحقيقية المذكورة بجوار المعرّف داخل مفتاح الرسالة */
function uc_wa_key_phone(array $k): string
{
    foreach (['remoteJidAlt', 'senderPn', 'previousRemoteJid'] as $f) if (is_string($k[$f] ?? null) && ($p = uc_wa_jid_phone($k[$f])) !== '') return $p;
    return '';
}

/**
 * محادثات الشخص الواحد في صف واحد. يحفظ واتساب الشخص نفسه بمعرّفين: رقمه (@s.whatsapp.net) ومعرّف مخفي (@lid)،
 * فتنقسم رسائله بينهما. الدمج بالرقم المؤكد فقط، لا بالاسم: قد يحمل شخصان الاسم نفسه.
 * $map: معرّف مخفي => رقم، ويتعلّم من كل محادثة. $lookup يسأل عن معرّف لم نعرف رقمه بعد.
 */
function uc_wa_merge_chats(array $rows, array &$map, ?callable $lookup = null): array
{
    foreach ($rows as $c) { if (!is_array($c)) continue; // التعلّم أولًا، فقد يأتي الدليل من صف لاحق
        $jid = (string)($c['remoteJid'] ?? $c['id'] ?? ''); $k = (array)($c['lastMessage']['key'] ?? []); $alt = (string)($k['remoteJidAlt'] ?? $c['remoteJidAlt'] ?? '');
        if (substr($jid, -4) === '@lid') { if (($p = uc_wa_key_phone($k + ['remoteJidAlt' => $alt])) !== '') $map[$jid] = $p; }
        elseif (substr($alt, -4) === '@lid' && ($p = uc_wa_jid_phone($jid)) !== '') $map[$alt] = $p;
    }
    $out = [];
    foreach ($rows as $c) { if (!is_array($c)) continue;
        $jid = (string)($c['remoteJid'] ?? $c['id'] ?? ''); $hid = substr($jid, -4) === '@lid';
        $ph = $hid ? (string)($map[$jid] ?? '') : uc_wa_jid_phone($jid);
        if ($hid && $ph === '' && $lookup) $ph = (string)$lookup($jid);
        $lm = (array)($c['lastMessage'] ?? []); $anon = $ph === '';
        if ($anon) { if (!$hid || !preg_match('/^\d+/', $jid, $dm) || (!$lm && !(int)($c['unreadCount'] ?? 0))) continue; $ph = 'lid' . $dm[0]; } // رقم لا يكشفه واتساب: تظهر المحادثة باسم صاحبها حتى لا تفوت رسالته
        $msg = $lm['message'] ?? null; $me = !empty($lm['key']['fromMe']);
        $row = ['phone' => $ph, 'anon' => $anon, 'jids' => [$jid => 1], 'name' => $me && isset($c['lastMessage']['pushName']) && ($c['pushName'] ?? '') === $c['lastMessage']['pushName'] ? '' : trim((string)($c['pushName'] ?? $c['name'] ?? '')),
            'body' => (string)($msg['conversation'] ?? $msg['extendedTextMessage']['text'] ?? ($msg !== null ? '📎' : '')), 'fromMe' => $me,
            'ts' => (int)($lm['messageTimestamp'] ?? 0) ?: (strtotime((string)($c['updatedAt'] ?? '')) ?: 0), 'unread' => max(0, (int)($c['unreadCount'] ?? 0))];
        if (!isset($out[$ph])) { $out[$ph] = $row; continue; }
        $o = $out[$ph]; [$n, $old] = $row['ts'] > $o['ts'] ? [$row, $o] : [$o, $row]; // آخر رسالة من أي من المعرّفين
        $n['jids'] = $o['jids'] + $row['jids']; $n['unread'] = $o['unread'] + $row['unread']; if ($n['name'] === '') $n['name'] = $old['name'];
        $out[$ph] = $n;
    }
    foreach ($out as &$o) $o['jids'] = array_map('strval', array_keys($o['jids'])); unset($o);
    $out = array_values($out); usort($out, function ($x, $y) { return $y['ts'] <=> $x['ts']; });
    return $out;
}

/** دمج يدوي حفظه صاحب الرقم: j = تابع => أساسي، x = أرقام فصلها بنفسه فلا يعيدها الدمج التلقائي */
function uc_wa_join_get($uid): array { $v = json_decode((string)setting('uc_wa_join_' . $uid, ''), true) ?: []; return ['j' => (array)($v['j'] ?? []), 'x' => (array)($v['x'] ?? [])]; }
function uc_wa_join_put($uid, array $v): void { save_setting('uc_wa_join_' . $uid, $v['j'] || $v['x'] ? json_encode(['j' => array_slice($v['j'], -500, null, true), 'x' => array_slice($v['x'], -500, null, true)]) : ''); }
/** معرّف المحادثة كما يظهر الآن: «lid…» الذي عُرف رقمه يصير الرقم */
function uc_wa_join_id(string $id, array $map): string { return strpos($id, 'lid') === 0 ? ((string)($map[substr($id, 3) . '@lid'] ?? '') ?: $id) : $id; }

/** يدمج b في a. الأساسي هو الرقم المعروف إن كان الآخر بلا رقم. يعيد معرّف المحادثة بعد الدمج */
function uc_wa_join($uid, string $a, string $b): string
{
    if (strpos($a, 'lid') === 0 && strpos($b, 'lid') !== 0) [$a, $b] = [$b, $a];
    if ($a === $b) return $a;
    $v = uc_wa_join_get($uid); unset($v['j'][$a], $v['x'][$b], $v['x'][$a]);
    foreach ($v['j'] as $c => $p) if ((string)$p === $b) $v['j'][$c] = $a;
    $v['j'][$b] = $a; uc_wa_join_put($uid, $v); return $a;
}
function uc_wa_split($uid, string $id): void
{
    $v = uc_wa_join_get($uid); $map = (array)((json_decode((string)setting('uc_wa_lid_' . $uid, ''), true) ?: [])['map'] ?? []);
    foreach (array_keys($v['j']) as $c) if (uc_wa_join_id((string)$c, $map) === $id) unset($v['j'][$c]);
    $v['x'][$id] = 1; uc_wa_join_put($uid, $v);
}

/** أرقام العميل الواحد في عملاء الشركة: [[الرقم الأساسي، رقم إضافي…]…]. الرقم المسجل لأكثر من عميل لا يدل على شخص واحد فيُستبعد */
function uc_wa_lead_groups(int $wid): array
{
    $g = []; $n = [];
    try { $st = db()->prepare("SELECT phone, phones FROM crm_leads WHERE workspace_id = ? AND phones IS NOT NULL AND phones NOT IN ('', '[]') ORDER BY id DESC LIMIT 3000"); $st->execute([$wid]); $rows = $st->fetchAll(); } catch (Throwable $e) { return []; }
    foreach ($rows as $r) {
        $l = []; foreach (array_merge([(string)$r['phone']], (array)json_decode((string)$r['phones'], true)) as $p) { if (is_array($p)) $p = $p['phone'] ?? ($p['number'] ?? ''); $d = is_scalar($p) ? preg_replace('/\D+/', '', (string)$p) : ''; if (strpos($d, '00') === 0) $d = substr($d, 2); if (strlen($d) >= 10 && strlen($d) <= 15) $l[$d] = 1; }
        foreach ($l as $d => $_) $n[$d] = ($n[$d] ?? 0) + 1;
        $g[] = array_map('strval', array_keys($l));
    }
    $o = []; foreach ($g as $l) { $l = array_values(array_filter($l, function ($d) use ($n) { return $n[$d] === 1; })); if (count($l) > 1) $o[] = $l; }
    return $o;
}

/** يجمع محادثات الشخص الواحد: ما دمجه صاحب الرقم، ثم أرقام العميل نفسه. كل صف يحمل members */
function uc_wa_join_apply(array $rows, array $jn, array $map, array $groups = []): array
{
    $have = []; foreach ($rows as $r) $have[$r['phone']] = 1;
    $to = []; foreach ($jn['j'] as $c => $p) { $c = uc_wa_join_id((string)$c, $map); $p = uc_wa_join_id((string)$p, $map); if ($c !== $p) $to[$c] = $p; }
    $root = function (string $id) use (&$to): string { for ($i = 0, $s = []; $i < 20 && isset($to[$id]) && !isset($s[$id]); $i++) { $s[$id] = 1; $id = (string)$to[$id]; } return $id; };
    foreach ($groups as $g) { $g = array_values(array_filter($g, function ($p) use ($have, $jn) { return isset($have[$p]) && empty($jn['x'][$p]); }));
        for ($i = 1; $i < count($g); $i++) { $a = $root($g[0]); $b = $root($g[$i]); if ($a !== $b) $to[$b] = $a; } }
    $by = []; foreach ($rows as $r) $by[$root((string)$r['phone'])][] = $r;
    $out = [];
    foreach ($by as $id => $l) { $id = (string)$id;
        if (count($l) === 1 && $l[0]['phone'] === $id) { $out[] = $l[0] + ['members' => [$id]]; continue; }
        usort($l, function ($x, $y) { return $y['ts'] <=> $x['ts']; }); $n = $l[0]; $m = array_map(function ($r) { return (string)$r['phone']; }, $l);
        if (!in_array($id, $m, true) || strpos($id, 'lid') === 0) foreach ($m as $p) if (strpos($p, 'lid') !== 0) { $id = $p; break; } // الأساسي رقم معروف له محادثة
        $n['name'] = ''; foreach ($l as $r) if ($r['phone'] === $id && $r['name'] !== '') $n['name'] = $r['name'];
        $n['unread'] = 0; $n['jids'] = []; foreach ($l as $r) { if ($n['name'] === '') $n['name'] = $r['name']; $n['unread'] += $r['unread']; $n['jids'] = array_merge($n['jids'], $r['jids']); }
        $n['phone'] = $id; $n['anon'] = strpos($id, 'lid') === 0; $n['members'] = array_values(array_unique(array_merge([$id], $m))); $out[] = $n;
    }
    usort($out, function ($x, $y) { return $y['ts'] <=> $x['ts']; });
    return $out;
}

function uc_wa_chats($uid, string $q = '', array $groups = []): array
{
    try { $r = uc_wa_api('POST', '/chat/findChats/' . uc_wa_instance($uid), []); } catch (Throwable $e) { $GLOBALS['uc_wa_err'] = true; return []; }
    $key = 'uc_wa_lid_' . $uid; $sv = json_decode((string)setting($key, ''), true) ?: []; $map = (array)($sv['map'] ?? []); $miss = (array)($sv['miss'] ?? []); $names = (array)($sv['names'] ?? []); $was = [$map, $miss, $names]; $left = 4;
    $rows = uc_wa_merge_chats($r, $map, function (string $jid) use ($uid, &$map, &$miss, &$names, &$left): string { // معرّف بلا رقم: نبحث في رسائله، 4 في كل مرة، ومرة كل يوم لمن لم نجده
        if ($left < 1 || (int)($miss[$jid] ?? 0) > time() - 86400) return '';
        $left--;
        try { $f = uc_wa_api('POST', '/chat/findMessages/' . uc_wa_instance($uid), ['where' => ['key' => ['remoteJid' => $jid]], 'limit' => 30]); } catch (Throwable $e) { return ''; }
        $rec = (array)($f['messages']['records'] ?? $f['records'] ?? (array_is_list($f) ? $f : []));
        foreach ($rec as $m) if (is_array($m) && empty($m['key']['fromMe']) && trim((string)($m['pushName'] ?? '')) !== '') { $names[$jid] = mb_substr(trim((string)$m['pushName']), 0, 80); break; } // اسم صاحبها من رسالة كتبها هو
        foreach ($rec as $m) if (is_array($m) && ($p = uc_wa_key_phone((array)($m['key'] ?? []))) !== '') { unset($miss[$jid]); return $map[$jid] = $p; }
        $miss[$jid] = time(); return '';
    });
    foreach ($rows as &$rw) if ($rw['name'] === '') foreach ($rw['jids'] as $j) if (!empty($names[$j])) { $rw['name'] = (string)$names[$j]; break; } unset($rw);
    if ([$map, $miss, $names] !== $was) save_setting($key, json_encode(['names' => array_slice($names, -3000, null, true), 'map' => array_slice($map, -3000, null, true), 'miss' => array_slice($miss, -500, null, true)]));
    $rows = uc_wa_join_apply($rows, uc_wa_join_get($uid), $map, $groups);
    if ($q !== '') { $qd = preg_replace('/\D+/', '', $q); $qd = strpos($q, '00') === 0 ? substr($qd, 2) : ltrim($qd, '0'); // «010…» و«0020…» و«+20 10…» تجد الرقم نفسه
        $rows = array_values(array_filter($rows, function ($c) use ($q, $qd) { return mb_stripos($c['name'], $q) !== false || ($qd !== '' && preg_match('/^[\d\s+().-]+$/', $q) && array_filter($c['members'], function ($p) use ($qd) { return strpos($p, 'lid') !== 0 && strpos($p, $qd) !== false; })); })); }
    return array_slice($rows, 0, 400);
}

/** رقم معرّف مخفي عُرف لاحقًا. '' = لم يُعرف بعد */
function uc_wa_lid_phone($uid, string $jid): string { $sv = json_decode((string)setting('uc_wa_lid_' . $uid, ''), true) ?: []; return (string)($sv['map'][$jid] ?? ''); }

/** رسائل الشخص من كل معرّفاته، مرتبة وبلا تكرار */
function uc_wa_messages_all($uid, array $jids): array
{
    $by = []; $n = 0;
    foreach (array_slice(array_unique($jids), 0, 8) as $j) foreach (uc_wa_messages($uid, (string)$j) as $m) { $m['jid'] = (string)$j; $k = $m['id'] !== '' ? $m['id'] : '#' . $n++;
        if (isset($by[$k])) $by[$k]['ack'] = max($by[$k]['ack'], $m['ack']); else $by[$k] = $m; }
    $by = array_values($by); usort($by, function ($a, $b) { return $a['ts'] <=> $b['ts']; });
    return $by;
}

function uc_wa_messages($uid, string $phone): array
{
    $inst = uc_wa_instance($uid);
    try { $r = uc_wa_api('POST', '/chat/findMessages/' . $inst, ['where' => ['key' => ['remoteJid' => strpos($phone, '@') !== false ? $phone : $phone . '@s.whatsapp.net']], 'limit' => 120]); } catch (Throwable $e) { $GLOBALS['uc_wa_err'] = true; return []; }
    $rec = $r['messages']['records'] ?? $r['records'] ?? (array_is_list($r) ? $r : []);
    $out = [];
    foreach ($rec as $m) { $msg = $m['message'] ?? []; $type = 'text'; $mime = ''; $dur = 0;
        foreach (['stickerMessage' => 'sticker', 'imageMessage' => 'image', 'audioMessage' => 'audio', 'videoMessage' => 'video', 'documentMessage' => 'document', 'documentWithCaptionMessage' => 'document'] as $k => $tp) if (isset($msg[$k])) { $type = $tp; $mm = $msg[$k]['message']['documentMessage'] ?? $msg[$k]; $mime = (string)($mm['mimetype'] ?? ''); $dur = (int)($mm['seconds'] ?? 0); $fn = (string)($mm['fileName'] ?? ''); break; }
        $t = (string)($msg['conversation'] ?? $msg['extendedTextMessage']['text'] ?? $msg['imageMessage']['caption'] ?? $msg['videoMessage']['caption'] ?? '');
        if ($t === '' && $type === 'text') { if (isset($msg['reactionMessage'])) continue; $t = isset($msg['locationMessage']) ? '📍 ' . t('موقع') : (isset($msg['contactMessage']) ? '👤 ' . (string)($msg['contactMessage']['displayName'] ?? '') : '📎'); }
        $ack = 1; foreach ((array)($m['MessageUpdate'] ?? []) as $u) { $st = (string)($u['status'] ?? ''); $ack = max($ack, $st === 'READ' || $st === 'PLAYED' ? 3 : ($st === 'DELIVERY_ACK' ? 2 : 1)); }
        $out[] = ['ack' => $ack, 'id' => (string)($m['key']['id'] ?? ''), 'role' => !empty($m['key']['fromMe']) ? 'staff' : 'user', 'body' => $t, 'type' => $type, 'mime' => $mime, 'dur' => $dur, 'file' => $fn ?? '', 'ts' => (int)($m['messageTimestamp'] ?? 0)]; unset($fn); }
    // بعض الأرقام لا يحفظ الخادم حالات رسائلها: نعرضها «وصلت» بدل «أُرسلت» حتى لا تبدو معلّقة
    if (!array_filter($rec, function ($m) { return !empty($m['MessageUpdate']); })) foreach ($out as &$o) $o['ack'] = 2; unset($o);
    usort($out, function ($a, $b) { return $a['ts'] <=> $b['ts']; });
    return $out;
}

/** ملف وسائط رسالة (ملصق/صورة/صوت/فيديو/مستند) كبايتات + نوعه */
function uc_wa_media($uid, string $msgId): ?array
{
    $inst = uc_wa_instance($uid);
    $k = 'ucm_' . $inst . '_' . preg_replace('/[^A-Za-z0-9]/', '', $msgId); $dir = sys_get_temp_dir() . '/ucm'; @mkdir($dir, 0700, true); $f = $dir . '/' . $k;
    if ($msgId === '' || strlen($k) > 200) return null;
    if (mt_rand(1, 50) === 1) foreach (glob($dir . '/ucm_*') ?: [] as $o) if (@filemtime($o) < time() - 7 * 86400) @unlink($o);
    if (is_file($f . '.bin') && is_file($f . '.t')) return ['bytes' => file_get_contents($f . '.bin'), 'mime' => file_get_contents($f . '.t')];
    if (is_file($f . '.no') && filemtime($f . '.no') > time() - 21600) return null; // ملف انتهت صلاحيته في واتساب: لا نطلبه مع كل فتح للمحادثة
    try { $r = uc_wa_api('POST', '/chat/getBase64FromMediaMessage/' . $inst, ['message' => ['key' => ['id' => $msgId]], 'convertToMp4' => false]); } catch (Throwable $e) { if ((int)($GLOBALS['uc_wa_http'] ?? 0) >= 400) @touch($f . '.no', time() - 18000); return null; } // رفض صريح: نعيد المحاولة بعد ساعة
    $b = base64_decode((string)($r['base64'] ?? ''), true); if ($b === false || $b === '') { @touch($f . '.no'); return null; }
    $mime = (string)($r['mimetype'] ?? 'application/octet-stream'); $mime = trim(explode(';', $mime)[0]);
    @file_put_contents($f . '.bin', $b); @file_put_contents($f . '.t', $mime);
    return ['bytes' => $b, 'mime' => $mime];
}

/** علامات الإرسال كما في واتساب: ✓ أُرسلت، ✓✓ وصلت، ✓✓ زرقاء قُرئت */
function uc_wa_tick(int $ack, bool $failed = false): string
{
    if ($failed) return '<i class="waa-x" title="' . e(t('فشل الإرسال')) . '">!</i>';
    $one = '<path d="M11.1 3.5 5.3 9.3 2.9 6.9 2 7.8l3.3 3.3 6.7-6.7z"/>';
    $two = '<path d="M15.1 3.5 9.3 9.3l-.9-.9-.9.9 1.8 1.8 6.7-6.7zM11.1 3.5 5.3 9.3 2.9 6.9 2 7.8l3.3 3.3 6.7-6.7z"/>';
    $t = [1 => t('أُرسلت'), 2 => t('وصلت'), 3 => t('قُرئت')][$ack] ?? '';
    return '<svg class="wx-ck a' . $ack . '" viewBox="0 0 17 14" width="17" height="14" aria-label="' . e($t) . '"><g fill="currentColor">' . ($ack >= 2 ? $two : $one) . '</g></svg>';
}
