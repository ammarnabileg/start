<?php
/**
 * أرقام التليفون، المكالمات، والـ SMS (Zernio: Phone Numbers / SMS / Voice / Calls / Branded Calling / iMessage / RCS).
 * كل الدوال بتاخد Zernio $z. الكتابة (شراء/إلغاء رقم، إرسال SMS، مكالمة) بتكلف فلوس، فالصفحات بتحميها.
 */

/* ---------- الحماية: أخطاء مفهومة، روابط آمنة، ومنع تكرار ما يُدفع ثمنه ---------- */

/** هل نتيجة الطلب مجهولة (انقطع الاتصال أو تعطّلت الخدمة)؟ قد يكون الطلب نُفّذ رغم الخطأ */
function ph_unknown(Throwable $ex): bool
{
    $s = $ex instanceof ZernioException ? (int)$ex->status : 0;
    return $s === 0 || $s === 408 || $s >= 500;
}

/** رسالة خطأ للمستخدم. النص التقني يُكتب في سجل الخادم فقط. $write: الطلب كان يغيّر شيئًا أو يكلّف مالًا */
function ph_err(Throwable $ex, bool $write = false): string
{
    $s = $ex instanceof ZernioException ? (int)$ex->status : 0;
    error_log('phone/gmb api ' . $s . ': ' . mb_substr($ex->getMessage(), 0, 400));
    if ($s === 401 || $s === 403) return t('رفضت خدمة الاتصال الطلب لأن الربط يحتاج إلى مراجعة. يستطيع مالك الشركة إعادة الربط من صفحة الحسابات.');
    if ($s === 402) return t('لم يُنفّذ الطلب لأن الدفع لم يكتمل. راجع طريقة الدفع في خدمة الاتصال ثم أعد المحاولة.');
    if ($s === 404) return t('لم يعد هذا العنصر موجودًا. حدّث الصفحة ثم حاول مرة أخرى.');
    if ($s === 409) return t('تعارض الطلب مع عملية أخرى جارية. انتظر قليلًا ثم حدّث الصفحة.');
    if ($s === 429) return t('عدد الطلبات كبير الآن. انتظر دقيقة ثم أعد المحاولة.');
    if ($s >= 400 && $s < 500) return t('لم تقبل الخدمة البيانات المرسلة. راجع القيم التي أدخلتها ثم أعد المحاولة.');
    return $write ? t('انقطع الاتصال قبل وصول النتيجة، وقد يكون الطلب نُفّذ. حدّث الصفحة وتأكد قبل المحاولة مرة أخرى.') : t('تعذّر تحميل البيانات الآن. غالبًا مشكلة مؤقتة؛ أعد المحاولة بعد قليل.');
}

/** صندوق خطأ التحميل مع زر إعادة المحاولة */
function ph_error_state(string $msg): void
{
    echo '<div class="ds-state ds-state--error" role="alert"><div class="ds-state-ico">' . ui_icon('alert', 'w-7 h-7') . '</div><div class="ds-state-title">' . e(t('تعذّر تحميل الصفحة')) . '</div><div class="ds-state-text">' . e($msg) . '</div>'
        . '<div class="ds-state-actions"><a class="btn-primary" href="' . e((string)($_SERVER['REQUEST_URI'] ?? '')) . '">' . e(t('أعد المحاولة')) . '</a></div></div>';
}

/** رابط خارجي نعرضه أو نحوّل إليه: https فقط */
function ph_https($u): string
{
    $u = trim((string)$u);
    return preg_match('#^https://[a-z0-9.-]+\.[a-z]{2,}(:\d+)?([/?\#]|$)#i', $u) && !preg_match('/[\s"\'<>]/', $u) ? $u : '';
}

/**
 * حجز عملية تكلّف مالًا قبل تنفيذها: يرجع false لو العملية نفسها محجوزة من طلب آخر خلال $ttl ثانية.
 * الحجز ذرّي (setting_json_edit بقفل)، فالضغط المزدوج وإعادة الإرسال لا ينفّذان الطلب مرتين.
 */
function ph_claim(string $kind, string $sig, int $ttl): bool
{
    $k = $kind . ':' . substr(sha1($sig), 0, 20); $got = false; $now = time();
    setting_json_edit('ph_once_' . (int)ws('id'), function ($all) use ($k, $ttl, $now, &$got) {
        $all = array_filter((array)$all, function ($until) use ($now) { return (int)$until > $now; });
        if (!isset($all[$k])) { $got = true; $all[$k] = $now + $ttl; }
        return $all;
    });
    return $got;
}

/** فك الحجز لو الخدمة رفضت الطلب صراحة (لم يُنفّذ شيء) */
function ph_unclaim(string $kind, string $sig): void
{
    $k = $kind . ':' . substr(sha1($sig), 0, 20);
    setting_json_edit('ph_once_' . (int)ws('id'), function ($all) use ($k) { unset($all[$k]); return (array)$all; });
}

/** حد أقصى لعدد العمليات المكلفة في مدة. يحجز مكانًا ذرّيًا ويرجع false عند بلوغ الحد */
function ph_quota(string $kind, int $max, int $window): bool
{
    $ok = false; $now = time();
    setting_json_edit('ph_rate_' . $kind . '_' . (int)ws('id'), function ($all) use ($max, $window, $now, &$ok) {
        $all = array_values(array_filter((array)$all, function ($x) use ($now, $window) { return (int)$x > $now - $window; }));
        if (count($all) < $max) { $ok = true; $all[] = $now; }
        return $all;
    });
    return $ok;
}

/** رقم من أرقام الشركة بالمعرّف، من الخدمة مباشرة لا من النسخة المؤقتة. null لو ليس لها */
function ph_own_number(Zernio $z, string $id): ?array
{
    if ($id === '') return null;
    foreach (ph_numbers_fresh($z) as $n) if (hash_equals((string)($n['_id'] ?? $n['id'] ?? ''), $id)) return $n;
    return null;
}

function ph_numbers_fresh(Zernio $z): array
{
    $prev = Zernio::$noCache; Zernio::$noCache = true;
    try { return (array)(ph_numbers($z)['numbers'] ?? []); } finally { Zernio::$noCache = $prev; }
}

/** أنواع الأرقام لدولة بشكل موحد: [['t'=>, 'cents'=>?int, 'sms'=>?bool, 'kyc'=>bool]] */
function ph_types(array $c): array
{
    $o = [];
    foreach ((array)($c['types'] ?? []) as $ty) {
        if (is_string($ty)) $ty = ['numberType' => $ty];
        if (!is_array($ty) || empty($ty['numberType'])) continue;
        $cents = $ty['monthlyCents'] ?? $c['monthlyCents'] ?? null;
        $o[] = ['t' => (string)$ty['numberType'], 'cents' => is_numeric($cents) ? (int)$cents : null, 'sms' => array_key_exists('smsAvailable', $ty) ? (bool)$ty['smsAvailable'] : null, 'kyc' => (bool)($ty['needsKyc'] ?? $c['needsKyc'] ?? false)];
    }
    return $o;
}

/** عرض شراء رقم في دولة ونوع: السعر وهل يحتاج هوية. null لو الدولة أو النوع غير متاحين */
function ph_offer(array $countries, string $country, string $type): ?array
{
    foreach ($countries as $c) {
        if (strtoupper((string)($c['code'] ?? '')) !== $country) continue;
        $ts = ph_types($c);
        if ($type === '') return ['cents' => is_numeric($c['monthlyCents'] ?? null) ? (int)$c['monthlyCents'] : null, 'kyc' => $ts ? !array_filter($ts, function ($x) { return !$x['kyc']; }) : !empty($c['needsKyc']), 'sms' => null, 't' => ''];
        foreach ($ts as $x) if ($x['t'] === $type) return $x;
        return null;
    }
    return null;
}

/** أرقام عربية أو فارسية إلى لاتينية */
function ph_digits(string $s): string
{
    return strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
}

/** أجزاء رسالة SMS: GSM-7 أو Unicode، بحساب الحروف الممتدة ووحدات UTF-16 كما تحسبها الشبكات */
function ph_sms_parts(string $text): array
{
    $gsm = '@£$¥èéùìòÇ' . "\n" . 'Øø' . "\r" . 'ÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà'; $ext = '^{}\\[~]|€';
    $len = 0; $uni = false;
    foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $c) {
        if (mb_strpos($gsm, $c) !== false) $len++; elseif (mb_strpos($ext, $c) !== false) $len += 2; else { $uni = true; break; }
    }
    if ($uni) $len = intdiv(strlen((string)mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2);
    [$one, $many] = $uni ? [70, 67] : [160, 153];
    return ['len' => $len, 'unicode' => $uni, 'parts' => $len === 0 ? 0 : ($len <= $one ? 1 : (int)ceil($len / $many))];
}

/* ---------- الأرقام ---------- */

/** كل أرقام الشركة: ['numbers'=>[], 'connected'=>[], 'imessage'=>[], 'sandbox'=>?] */
function ph_numbers(Zernio $z): array
{
    $r = $z->request('GET', '/v1/phone-numbers', ['profileId' => zernio_profile()]);
    // رقم مربوط بحساب لا يراه العضو المقيّد: لا يُعرض عليه ولا يتصل أو يرسل منه ولا يلغيه
    if (function_exists('acc_allowed') && acc_allowed() !== null) $r['numbers'] = array_values(array_filter((array)($r['numbers'] ?? []), function ($n) { $a = $n['socialAccountId'] ?? ''; if (is_array($a)) $a = $a['_id'] ?? ''; return (string)$a === '' || acc_ok((string)$a); }));
    return $r;
}

function ph_number(Zernio $z, string $id): array
{
    return $z->request('GET', '/v1/phone-numbers/' . rawurlencode($id));
}

/** الدول المتاحة للشراء ومعاها السعر الشهري (بالسنت) لكل نوع */
function ph_countries(Zernio $z): array
{
    return $z->request('GET', '/v1/phone-numbers/countries')['countries'] ?? [];
}

function ph_available(Zernio $z, array $q): array
{
    return $z->request('GET', '/v1/phone-numbers/available', $q);
}

/** شراء رقم (بيكلف فلوس شهرياً) */
function ph_purchase(Zernio $z, array $body): array
{
    return $z->request('POST', '/v1/phone-numbers/purchase', [], $body);
}

/** إلغاء رقم نهائياً (مالوش رجوع) */
function ph_release(Zernio $z, string $id): array
{
    return $z->request('DELETE', '/v1/phone-numbers/' . rawurlencode($id));
}

/** الأسباب اللي المراجع رفض بيها الرقم (للأرقام المرفوضة) */
function ph_remediation(Zernio $z, string $id): array
{
    return $z->request('GET', '/v1/phone-numbers/' . rawurlencode($id) . '/remediate');
}

/* ---------- SMS ---------- */

function ph_send_sms(Zernio $z, string $from, string $to, string $text): array
{
    return $z->request('POST', '/v1/sms/messages', [], ['from' => $from, 'to' => $to, 'text' => $text]);
}

function ph_registrations(Zernio $z): array
{
    return $z->request('GET', '/v1/sms/registrations')['registrations'] ?? [];
}

function ph_opt_outs(Zernio $z, int $limit = 200): array
{
    return $z->request('GET', '/v1/sms/opt-outs', ['limit' => $limit]);
}

/**
 * هل طلب صاحب الرقم إيقاف الرسائل؟ فحص واحد للقناتين: قائمة خدمة الأرقام، وما وصل إلى «رقمي».
 * $paid = false: الإرسال من «رقمي»، فلا يتعطل إن كانت خدمة الأرقام غير متاحة لهذه الشركة أصلًا.
 * يعيد '' (لم يطلب)، أو 'stop'، أو 'unsure' إن تعذّرت قراءة القائمة حديثة وكاملة.
 */
function ph_sms_stop(?Zernio $z, int $wid, string $to, bool $paid = true): string
{
    if (function_exists('smsgate_opted_out') && smsgate_opted_out($wid, $to)) return 'stop';
    if (!$z) return '';
    $d = preg_replace('/\D/', '', $to); $nc = Zernio::$noCache; Zernio::$noCache = true; $old = false; $oo = [];
    try { $oo = sess_free(function () use ($z) { return ph_opt_outs($z, 5000); }); $old = Zernio::$lastStale; } catch (ZernioException $ex) { if (!$paid && in_array((int)$ex->status, [401, 402, 403, 404], true)) return ''; $old = true; } finally { Zernio::$noCache = $nc; }
    foreach ((array)($oo['optOuts'] ?? []) as $o) if (preg_replace('/\D/', '', (string)($o['phoneNumber'] ?? '')) === $d) return 'stop';
    return $old || !is_array($oo['optOuts'] ?? null) || count($oo['optOuts']) >= 5000 ? 'unsure' : '';
}

/** بصمة إعدادات المكالمات لرقم: يرسلها النموذج، فلا تعيد نافذة قديمة ما عدّله زميل */
function ph_voice_sig(array $n): string
{
    return substr(sha1(json_encode([(string)($n['pstnForwardTo'] ?? ''), !isset($n['voicemailEnabled']) || $n['voicemailEnabled'], (string)($n['voicemailGreeting'] ?? '')])), 0, 16);
}

/** محادثات SMS / iMessage من صندوق الرسائل الموحد */
function ph_conversations(Zernio $z, string $platform, int $limit = 30): array
{
    return $z->request('GET', '/v1/inbox/conversations', ['profileId' => zernio_profile(), 'platform' => $platform, 'limit' => $limit])['data'] ?? [];
}

function ph_rcs_agents(Zernio $z): array
{
    return $z->request('GET', '/v1/rcs/agents')['agents'] ?? [];
}

/* ---------- المكالمات ---------- */

function ph_calls(Zernio $z, array $q): array
{
    return $z->request('GET', '/v1/calls', $q + ['profileId' => zernio_profile()]);
}

function ph_call(Zernio $z, string $id): array
{
    if (!preg_match('/^[A-Za-z0-9_:.-]{1,100}$/', $id)) throw new ZernioException(t('المكالمة غير موجودة.'), 404);
    $r = $z->request('GET', '/v1/calls/' . rawurlencode($id));
    $c = (array)($r['call'] ?? $r);
    if (!ph_call_ok($c)) throw new ZernioException(t('المكالمة غير موجودة.'), 404); // تخص بروفايل شركة أخرى على الربط نفسه
    return $c;
}

/** هل المكالمة لهذه الشركة، وعلى حساب مسموح لهذا العضو؟ */
function ph_call_ok(array $c): bool
{
    $p = $c['profileId'] ?? ''; if (is_array($p)) $p = $p['_id'] ?? '';
    $mine = (string)zernio_profile();
    if ($p !== '' && $mine !== '' && (string)$p !== $mine) return false;
    $a = $c['accountId'] ?? ''; if (is_array($a)) $a = $a['_id'] ?? '';
    return $a === '' || $a === null || !function_exists('acc_ok') || acc_ok((string)$a);
}

function ph_call_recording(Zernio $z, string $id): string
{
    return (string)($z->request('GET', '/v1/calls/' . rawurlencode($id) . '/recording', ['as' => 'json'])['url'] ?? '');
}

function ph_call_estimate(Zernio $z, string $to, string $from = ''): array
{
    return $z->request('GET', '/v1/voice/calls/estimate', ['to' => $to, 'from' => $from, 'minutes' => 1]);
}

/** مكالمة صادرة (بتكلف فلوس) */
function ph_place_call(Zernio $z, array $body): array
{
    return $z->request('POST', '/v1/voice/calls', [], $body);
}

/** تفعيل المكالمات على رقم وتحديث إعداداتها (التحويل، البريد الصوتي) */
function ph_voice_settings(Zernio $z, string $id, array $body): array
{
    return $z->request('POST', '/v1/phone-numbers/' . rawurlencode($id) . '/voice', [], $body);
}

function ph_branded_identities(Zernio $z): array
{
    return $z->request('GET', '/v1/branded-calling/identities')['identities'] ?? [];
}

/* ---------- مساعدات العرض ---------- */

/** يحول رقم لصيغة E.164 (+ وأرقام بس)، أو '' لو مش صالح */
function ph_e164(string $s): string
{
    $s = trim(ph_digits($s));
    if (strpos($s, '00') === 0) $s = '+' . substr($s, 2);
    $d = preg_replace('/\D/', '', $s);
    if ($s === '' || $s[0] !== '+' || strlen($d) < 7 || strlen($d) > 15) return '';
    return '+' . $d;
}

function ph_money_cents($cents): string
{
    if (!is_numeric($cents)) return '—';
    return '$' . number_format(((int)$cents) / 100, 2);
}

function ph_duration(int $sec): string
{
    return sprintf('%d:%02d', intdiv($sec, 60), $sec % 60);
}

function ph_status_badge(string $s): string
{
    $s = strtolower($s);
    $map = [
        'active' => ['badge-green', t('شغال')],
        'provisioning' => ['bg-amber-100 text-amber-800', t('بيتجهز')],
        'verifying' => ['bg-amber-100 text-amber-800', t('بيتأكد')],
        'pending_payment' => ['bg-amber-100 text-amber-800', t('مستني الدفع')],
        'pending_regulatory' => ['bg-amber-100 text-amber-800', t('تحت المراجعة القانونية')],
        'regulatory_declined' => ['bg-red-100 text-red-800', t('المراجعة رفضته')],
        'suspended' => ['bg-red-100 text-red-800', t('متوقف')],
        'releasing' => ['bg-ink-100 text-ink-700', t('بيتلغي')],
        'released' => ['bg-ink-100 text-ink-700', t('اتلغى')],
    ];
    [$cls, $label] = $map[$s] ?? ['bg-ink-100 text-ink-700', t('حالة غير معروفة')];
    return '<span class="badge ' . e($cls) . '">' . e($label) . '</span>';
}

function ph_reg_status_badge(string $s): string
{
    $s = strtolower($s);
    $map = [
        'approved' => ['badge-green', t('مقبول')],
        'pending' => ['bg-amber-100 text-amber-800', t('تحت المراجعة')],
        'requested' => ['bg-amber-100 text-amber-800', t('تحت المراجعة')],
        'changes_requested' => ['bg-amber-100 text-amber-800', t('مطلوب تعديلات')],
        'rejected' => ['bg-red-100 text-red-800', t('مرفوض')],
        'deactivated' => ['bg-ink-100 text-ink-700', t('متوقف')],
        'active' => ['badge-green', t('مقبول')], 'verified' => ['badge-green', t('مقبول')], 'connected' => ['badge-green', t('مقبول')],
        'in_review' => ['bg-amber-100 text-amber-800', t('تحت المراجعة')], 'submitted' => ['bg-amber-100 text-amber-800', t('تحت المراجعة')], 'provisioning' => ['bg-amber-100 text-amber-800', t('بيتجهز')],
        'declined' => ['bg-red-100 text-red-800', t('مرفوض')], 'failed' => ['bg-red-100 text-red-800', t('مرفوض')], 'suspended' => ['bg-ink-100 text-ink-700', t('متوقف')],
    ];
    [$cls, $label] = $map[$s] ?? ['bg-ink-100 text-ink-700', t('حالة غير معروفة')];
    return '<span class="badge ' . e($cls) . '">' . e($label) . '</span>';
}

/** خطوة جاية بكلام بسيط لرقم حسب حالته */
function ph_next_step(array $n): string
{
    $s = (string)($n['status'] ?? '');
    if ($s === 'regulatory_declined') return t('المراجعة رفضت بيانات الرقم. صحح الحاجات المرفوضة وابعتها تاني من غير ما تدفع تاني.');
    if (($n['regulatoryInfoStatus'] ?? '') === 'action_required') return t('المراجع طالب تصحيح في البيانات. صححها من الزرار اللي جنب الرسالة.');
    if ($s === 'pending_regulatory') return (!empty($n['verifyUrl']) || !empty($n['onfidoVerificationUrl'])) ? t('لازم صاحب الرقم يأكد هويته من لينك التحقق.') : t('الرقم تحت المراجعة. مش محتاج تعمل حاجة دلوقتي.');
    if ($s === 'pending_payment') return t('ضيف طريقة دفع في حساب التكامل عشان الرقم يتفعل.');
    if ($s === 'suspended') return t('الرقم متوقف. كلم الدعم الفني.');
    if ($s === 'active' && !empty($n['smsRequested']) && empty($n['smsSendApproved'])) {
        return !empty($n['smsRegistrationPending']) ? t('تسجيل الـ SMS تحت المراجعة عند شركات المحمول.') : t('الرسايل لأرقام أمريكا محتاجة تسجيل 10DLC الأول (من لوحة التكامل).');
    }
    return '';
}

/** هل المطلوب إجراء من الشركة فعلًا (لا مجرد انتظار مراجعة)؟ */
function ph_needs_action(array $n): bool
{
    $s = (string)($n['status'] ?? '');
    return in_array($s, ['regulatory_declined', 'pending_payment', 'suspended'], true) || ($n['regulatoryInfoStatus'] ?? '') === 'action_required'
        || ($s === 'pending_regulatory' && (!empty($n['verifyUrl']) || !empty($n['onfidoVerificationUrl'])))
        || ($s === 'active' && !empty($n['smsRequested']) && empty($n['smsSendApproved']) && empty($n['smsRegistrationPending']));
}

/** أرقام الشركة اللي تقدر تبعت SMS */
function ph_sms_numbers(array $numbers): array
{
    return array_values(array_filter($numbers, function ($n) {
        return ($n['status'] ?? '') === 'active' && (!empty($n['smsCapable']) || !empty($n['smsRequested']));
    }));
}

/** أرقام الشركة اللي عليها مكالمات عادية */
function ph_voice_numbers(array $numbers): array
{
    return array_values(array_filter($numbers, function ($n) {
        return ($n['status'] ?? '') === 'active' && !empty($n['pstnVoiceEnabled']);
    }));
}

/** أقل سعر شهري وعدد الدول كما يعلنهما المزوّد، محفوظان يومًا. فارغ لو تعذّر */
function ph_from(bool $sms = false): array
{
    $key = $sms ? 'ph_from_sms' : 'ph_from';
    $c = json_decode((string)setting($key, ''), true);
    if (is_array($c) && ($c['at'] ?? 0) > time() - 86400) return $c;
    $o = ['at' => time() - 82800, 'n' => 0, 'c' => null]; // تعذّر: نعيد بعد ساعة
    try { $z = zernio_or_null($er); if ($z) { $l = ph_countries($z); $p = array_filter(array_column($l, 'monthlyCents'), 'is_numeric');
        if ($sms) { $p = []; $l = array_filter($l, function ($c) use (&$p) { $ok = false; foreach (ph_types($c) as $ty) if ($ty['sms']) { $ok = true; if ($ty['cents'] !== null) $p[] = $ty['cents']; } return $ok; }); } /* الأنواع التي يصرّح المزوّد بأنها تدعم الرسائل فقط */ $o = ['at' => time(), 'n' => count($l), 'c' => $p ? (int)min($p) : null]; } } catch (Throwable $e) {}
    save_setting($key, json_encode($o));
    return $o;
}

/** لا أرقام بعد: ماذا تفعل هذه الصفحة، وكم يكلف الرقم، وزر واحد */
function ph_empty_numbers(string $for = 'numbers'): void
{
    $tx = ['calls' => [t('المكالمات تحتاج رقم هاتف'), t('هنا ترى سجل المكالمات الواردة والصادرة وتسجيلاتها وملخصاتها، وتتصل بعملائك من المتصفح.')],
        'sms' => [t('الرسائل النصية تحتاج رقم هاتف'), t('هنا ترسل رسائل نصية لعملائك وتتابع ردودهم. ليست كل الأرقام تدعم الرسائل، فاختر رقمًا يدعمها.')],
        'numbers' => [t('لا توجد أرقام هاتف لشركتك بعد'), t('الرقم الواحد يخدم المكالمات والرسائل النصية وواتساب حسب نوعه. ومن هنا تدير أرقامك وتكلفتها.')]][$for];
    $fr = can('phone.spend') ? ph_from($for === 'sms') : ['n' => 0, 'c' => null];
    ?>
    <div class="ds-state">
      <div class="ds-state-ico"><?= ui_icon('phone', 'w-7 h-7') ?></div>
      <div class="ds-state-title"><?= e($tx[0]) ?></div>
      <div class="ds-state-text"><?= e($tx[1]) ?></div>
      <?php if (can('phone.spend')): ?>
      <?php if ($fr['c'] !== null): ?><div class="ds-state-text"><?= e(t('السعر يبدأ من %s شهريًا، وعدد الدول المتاحة: %s. لا يُحسب شيء قبل أن تؤكد الشراء.', "\u{2066}" . ph_money_cents($fr['c']) . "\u{2069}", $fr['n'])) ?></div><?php endif; ?>
      <div class="ds-state-actions"><a class="btn-primary" href="<?= e(url('phone_numbers', ['buy' => 1])) ?>"><?= e(t('اختر رقمًا')) ?></a></div>
      <?php else: ?><div class="ds-state-text"><?= e(t('شراء الأرقام متاح لمن لديه صلاحية الإنفاق على الاتصالات. اطلبه من مالك الشركة.')) ?></div><?php endif; ?>
    </div>
    <?php
}

/* ---------- KYC من جوه المنصة ---------- */

/** مواصفات فورم بيانات الهوية لدولة/نوع (حقول text/date/address/file/action) */
function ph_kyc_spec(Zernio $z, string $country, string $type = ''): array
{
    return $z->request('GET', '/v1/phone-numbers/kyc', array_filter(['country' => $country, 'numberType' => $type]));
}

/** يبعت بيانات الهوية ويطلب الرقم (بيتحسب) */
function ph_kyc_submit(Zernio $z, array $body): array
{
    return $z->request('POST', '/v1/phone-numbers/kyc', [], $body);
}

/** يبعت التصحيحات لرقم المراجعة رفضته (نفس الطلب، مش بيتحسب تاني) */
function ph_remediate_submit(Zernio $z, string $id, array $body): array
{
    return $z->request('POST', '/v1/phone-numbers/' . rawurlencode($id) . '/remediate', [], $body);
}

/** علم الدولة كإيموجي (بيترسم على ويندوز بخط الأعلام اللي في app.css) */
function country_flag(string $cc): string
{
    $cc = strtoupper($cc);
    return preg_match('/^[A-Z]{2}$/', $cc) ? mb_chr(0x1F1E6 + ord($cc[0]) - 65) . mb_chr(0x1F1E6 + ord($cc[1]) - 65) : '🌐';
}
