<?php
/**
 * رقمي من موبايل أندرويد: تكامل مع تطبيق SMS Gateway for Android المفتوح المصدر (Apache-2.0)
 * https://github.com/capcom6/android-sms-gateway - الموبايل اللي فيه الخط بيبعت ويستقبل الرسايل،
 * والمنصة بتكلمه عن طريق سحابة التطبيق (api.sms-gate.app) أو سيرفر خاص.
 */

class SmsGateException extends Exception
{
    public $unknown = false; // لم تصل نتيجة الطلب: قد تكون الرسالة أُرسلت
    public $ask = 0; // يُرسل بعد تأكيد صريح من المرسل: 1 طلب الإيقاف، 2 تعذّر التأكد
}

function smsgate_conf(): ?array
{
    $c = connector('sms_gate');
    return $c ? $c['credentials'] + ['_id' => (int)$c['id'], '_settings' => $c['settings']] : null;
}

function smsgate_base(array $c): string
{
    if (($c['server'] ?? 'cloud') === 'private') {
        $u = rtrim((string)($c['url'] ?? ''), '/');
        if (!preg_match('#^https://#', $u)) throw new SmsGateException(t('رابط السيرفر الخاص لازم يبدأ بـ https://'));
        $hh = (string)parse_url($u, PHP_URL_HOST); $ips = filter_var($hh, FILTER_VALIDATE_IP) ? [$hh] : (gethostbynamel($hh) ?: []);
        if (!$ips || (function_exists('safe_fetch_public_ip') && array_filter($ips, function ($i) { return !safe_fetch_public_ip($i); }))) throw new SmsGateException(t('رابط السيرفر الخاص لازم يكون عنوان عام.'));
        $GLOBALS['smsgate_pin'] = [$hh . ':' . ((int)parse_url($u, PHP_URL_PORT) ?: 443) . ':' . implode(',', $ips)]; // كل العناوين المفحوصة: لو تعطّل أحدها يُجرَّب التالي
        return $u . '/api/3rdparty/v1';
    }
    return 'https://api.sms-gate.app/3rdparty/v1';
}

/** طلب للسيرفر - يرجع JSON متفكوك */
function smsgate_request(array $c, string $method, string $path, $body = null)
{
    if (trim((string)($c['user'] ?? '')) === '' || (string)($c['pass'] ?? '') === '') throw new SmsGateException(t('اكتب اسم المستخدم وكلمة السر من التطبيق.'));
    $GLOBALS['smsgate_pin'] = null; $ch = net_curl_init(smsgate_base($c) . $path);
    if (!empty($GLOBALS['smsgate_pin'])) curl_setopt_array($ch, [CURLOPT_RESOLVE => $GLOBALS['smsgate_pin'], CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]);
    $h = ['Accept: application/json'];
    if ($body !== null) $h[] = 'Content-Type: application/json';
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | (defined('DEMO_MODE') && DEMO_MODE ? CURLPROTO_HTTP : 0),
        CURLOPT_USERPWD => trim((string)$c['user']) . ':' . (string)$c['pass'], CURLOPT_HTTPHEADER => $h,
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($raw === false) { $x = new SmsGateException(net_friendly('SMS Gateway', $cerr)); $x->unknown = true; throw $x; }
    $j = json_decode((string)$raw, true);
    if ($code === 401 || $code === 403) throw new SmsGateException(t('اسم المستخدم أو كلمة السر غلط. انسخهم تاني من التطبيق.'));
    if ($code >= 400) {
        error_log('sms gateway ' . $code . ': ' . mb_substr((string)$raw, 0, 300));
        $x = new SmsGateException($code === 429 ? t('عدد الطلبات كبير الآن. انتظر دقيقة ثم أعد المحاولة.') : ($code >= 500 ? t('خدمة الهاتف المرسِل متعطلة الآن. حاول مرة أخرى بعد دقائق.') : t('رفضت خدمة الهاتف المرسِل الطلب. تأكد من الرقم ومن إعدادات التطبيق.')));
        $x->unknown = $code >= 500; throw $x;
    }
    return is_array($j) ? $j : [];
}

/** يبعت SMS من رقمك - يرجع الـ id بتاع الرسالة عند التطبيق */
function smsgate_send(array $c, string $to, string $text, string $id = ''): array
{
    $body = ($id !== '' ? ['id' => $id] : []) + ['textMessage' => ['text' => $text], 'phoneNumbers' => [$to], 'withDeliveryReport' => true];
    $sim = (int)($c['sim'] ?? 0);
    if ($sim >= 1 && $sim <= 3) $body['simNumber'] = $sim;
    return smsgate_request($c, 'POST', '/messages', $body);
}

/**
 * الإرسال من خط الشركة: كل الفحوص في مكان واحد (صفحة SMS وصفحة رقمي).
 * نسجّل الرسالة أولًا بمعرّف نولّده نحن ثم نرسلها به، فلا تضيع حالة وصلت مبكرًا ولا تُرسل رسالة بلا أثر.
 */
function smsgate_deliver(array $c, string $to, string $text, bool $optOk = false, ?callable $fake = null): int
{
    $wid = (int)ws('id'); $text = trim($text);
    if (!can('phone.spend')) throw new SmsGateException(t('إرسال الرسائل النصية يتطلب صلاحية الإنفاق على الأرقام.'));
    if (!preg_match('/^\+\d{7,15}$/', $to)) throw new SmsGateException(t('اكتب الرقم بالصيغة الدولية، مثلاً %s.', cx_phone()));
    if ($text === '') throw new SmsGateException(t('اكتب الرسالة الأول.'));
    if (ph_sms_parts($text)['parts'] > 10) throw new SmsGateException(t('الرسالة طويلة: الحد الأقصى 10 أجزاء. اختصر النص أو قسّمه.'));
    if (!$optOk && ($st = ph_sms_stop(zernio_or_null(), $wid, $to, false)) !== '') {
        $x = new SmsGateException($st === 'stop' ? t('طلب صاحب هذا الرقم إيقاف الرسائل (STOP). أكّد الإرسال صراحة إن كان لديك سبب.') : t('تعذّر التأكد من قائمة من طلبوا إيقاف الرسائل. أكّد الإرسال صراحة إن كنت متأكدًا أن هذا الرقم لم يطلب الإيقاف.'));
        $x->ask = $st === 'stop' ? 1 : 2; throw $x;
    }
    if (!ph_claim('mine', $to . '|' . $text, 60)) throw new SmsGateException(t('أُرسلت الرسالة نفسها إلى هذا الرقم قبل لحظات. انتظر دقيقة إن أردت تكرارها.'));
    if (!ph_quota('mine', 20, 60)) { ph_unclaim('mine', $to . '|' . $text); throw new SmsGateException(t('بعت رسايل كتير في دقيقة. استنى شوية عشان شركة الاتصالات ماتوقفش الخط.')); }
    $ext = bin2hex(random_bytes(16));
    $id = smsgate_log($wid, 'out', $to, $text, $ext, 'pending', null, (int)(current_user()['id'] ?? 0) ?: null);
    try {
        $r = $fake ? $fake('send', $to, $text) : sess_free(function () use ($c, $to, $text, $ext) { return smsgate_send($c, $to, $text, $ext); });
        $rid = mb_substr((string)($r['id'] ?? ''), 0, 64);
        if ($rid !== '' && $rid !== $ext) db()->prepare('UPDATE sms_gate_messages SET ext_id = ? WHERE id = ? AND workspace_id = ?')->execute([$rid, $id, $wid]);
        $s = strtolower((string)($r['state'] ?? 'pending'));
        if (in_array($s, ['processed', 'sent', 'delivered', 'failed'], true)) db()->prepare("UPDATE sms_gate_messages SET state = ? WHERE id = ? AND workspace_id = ? AND state = 'pending'")->execute([$s, $id, $wid]);
    } catch (Throwable $ex) {
        $unk = $ex instanceof SmsGateException && $ex->unknown;
        db()->prepare('UPDATE sms_gate_messages SET state = ?, error = ? WHERE id = ? AND workspace_id = ? AND state = ?')->execute([$unk ? 'unknown' : 'failed', mb_substr($ex->getMessage(), 0, 250), $id, $wid, 'pending']);
        if (!$unk) ph_unclaim('mine', $to . '|' . $text);
        throw $ex;
    }
    log_activity('sms_mine.send', $to . ' · ' . ph_sms_parts($text)['parts'] . ' SMS');
    return $id;
}

/** هل آخر كلمة تحكم أرسلها صاحب الرقم هي طلب إيقاف؟ (STOP ثم START ترجع الاشتراك) */
function smsgate_opted_out(int $wid, string $phone): bool
{
    $st = db()->prepare("SELECT body FROM sms_gate_messages WHERE workspace_id = ? AND phone = ? AND direction = 'in' AND CHAR_LENGTH(body) <= 20 ORDER BY created_at DESC, id DESC LIMIT 100");
    $st->execute([$wid, smsgate_norm($phone, $wid)]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $b) {
        $w = mb_strtolower((string)preg_replace('/^[\s\p{P}\p{S}\p{Cf}]+|[\s\p{P}\p{S}\p{Cf}]+$/u', '', (string)$b));
        if (in_array($w, ['stop', 'stopall', 'unsubscribe', 'cancel', 'quit', 'end', 'إلغاء', 'الغاء', 'إيقاف', 'ايقاف', 'وقف', 'توقف'], true)) return true;
        if (in_array($w, ['start', 'unstop', 'اشتراك', 'تفعيل'], true)) return false;
    }
    return false;
}

/** أرقام طلبت الإيقاف برسالة إلى «رقمي»: الرقم => وقت الطلب */
function smsgate_opt_list(int $wid): array
{
    $st = db()->prepare("SELECT phone, MAX(created_at) FROM sms_gate_messages WHERE workspace_id = ? AND direction = 'in' AND CHAR_LENGTH(body) <= 20 AND body REGEXP 'stop|unsubscribe|cancel|quit|end|إلغاء|الغاء|إيقاف|ايقاف|وقف' GROUP BY phone ORDER BY 2 DESC LIMIT 1000");
    $st->execute([$wid]); $o = []; foreach ($st->fetchAll(PDO::FETCH_NUM) as $r) if (smsgate_opted_out($wid, (string)$r[0])) $o[(string)$r[0]] = (string)$r[1];
    return $o;
}

/** رابط الويبهوك الخاص بالشركة دي (بتوكن سري) */
function smsgate_hook_url(array $c): string
{
    $tok = (string)($c['_settings']['hook_token'] ?? '');
    if ($tok === '') {
        // نقرأ الإعدادات الحالية داخل معاملة: لا نكتب نسخة قديمة فوق تعديل حدث الآن، ولا نولّد رمزين
        $pdo = db(); $pdo->beginTransaction();
        try {
            $q = $pdo->prepare('SELECT settings FROM connectors WHERE id = ? AND workspace_id = ? FOR UPDATE'); $q->execute([(int)$c['_id'], (int)ws('id')]);
            $set = json_decode((string)$q->fetchColumn(), true) ?: [];
            $tok = (string)($set['hook_token'] ?? '');
            if ($tok === '') { $tok = bin2hex(random_bytes(16)); $set['hook_token'] = $tok; $pdo->prepare('UPDATE connectors SET settings = ? WHERE id = ? AND workspace_id = ?')->execute([json_encode($set, JSON_UNESCAPED_UNICODE), (int)$c['_id'], (int)ws('id')]); $GLOBALS['conn_cache_drop'] = true; }
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }
    return base_url() . '/index.php?' . http_build_query(['p' => 'smsgate_hook', 'w' => (int)ws('id'), 't' => $tok]);
}

/** يسجّل الويبهوكات على التطبيق (استقبال + حالة الإرسال). يضيف الجديد أولًا ثم يحذف القديم، فلا ينقطع الاستقبال لو فشل التسجيل */
function smsgate_register_hooks(array $c): int
{
    if (strpos(base_url(), 'https://') !== 0) throw new SmsGateException(t('تحتاج المنصة إلى رابط https قبل تشغيل الاستقبال.'));
    $url = smsgate_hook_url($c);
    $old = (array)smsgate_request($c, 'GET', '/webhooks');
    $new = [];
    try {
        foreach (['sms:received', 'sms:sent', 'sms:delivered', 'sms:failed'] as $ev) { $r = smsgate_request($c, 'POST', '/webhooks', ['url' => $url, 'event' => $ev]); $new[] = (string)($r['id'] ?? ''); }
    } catch (Throwable $e) {
        foreach (array_filter($new) as $x) { try { if (!in_array($x, array_column(array_filter($old, 'is_array'), 'id'), true)) smsgate_request($c, 'DELETE', '/webhooks/' . rawurlencode($x)); } catch (Throwable $e2) {} }
        throw $e;
    }
    foreach ($old as $w) {
        if (is_array($w) && in_array((string)($w['id'] ?? ''), $new, true)) continue; // أعاد التطبيق المعرّف نفسه
        if (is_array($w) && (function ($wu) { parse_str((string)parse_url($wu, PHP_URL_QUERY), $q); return ($q['p'] ?? '') === 'smsgate_hook' && (int)($q['w'] ?? 0) === (int)ws('id'); })((string)($w['url'] ?? '')) && !empty($w['id'])) smsgate_request($c, 'DELETE', '/webhooks/' . rawurlencode((string)$w['id']));
    }
    return count($new);
}

function smsgate_norm(string $phone, ?int $wid = null): string
{
    if (preg_match('/\p{L}/u', $phone)) return mb_substr(trim($phone), 0, 32); // مرسل بالاسم (العمود 32 حرفًا)
    $p = substr(preg_replace('/(?!^)\+/', '', preg_replace('/[^\d+]/', '', ph_digits($phone))), 0, 32);
    if ($p === '' || $p === '+') return '';
    if (strpos($p, '00') === 0) return '+' . substr($p, 2);
    if ($p[0] === '+') return $p;
    // رقم محلي (01xxxxxxxxx): الصفر الأول = كود دولة الشركة
    $cc = ['EG' => '20', 'SA' => '966', 'AE' => '971', 'KW' => '965', 'QA' => '974', 'BH' => '973', 'OM' => '968', 'JO' => '962', 'LB' => '961', 'IQ' => '964', 'MA' => '212', 'DZ' => '213', 'TN' => '216', 'LY' => '218', 'SD' => '249', 'YE' => '967', 'PS' => '970', 'SY' => '963'][function_exists('ws_country') ? (string)ws_country($wid) : 'EG'] ?? '';
    if ($p[0] === '0' && $cc !== '' && strlen($p) >= 8) return '+' . $cc . substr($p, 1);
    if ($cc !== '' && strpos($p, $cc) === 0 && strlen($p) > 10) return '+' . $p; // مكتوب بالكود من غير +
    if ($p[0] !== '0' && strlen($p) >= 11) return '+' . $p; // رقم دولي مكتوب من غير +
    return $p; // قصير ومش واضح: نسيبه زي ما هو بدل ما نخمّن
}

function smsgate_log(int $wid, string $dir, string $phone, string $body, string $ext = '', string $state = '', ?int $sim = null, ?int $by = null, ?string $at = null): int
{
    db()->prepare('INSERT INTO sms_gate_messages (workspace_id, direction, phone, body, ext_id, state, sim, sent_by, seen, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
        ->execute([$wid, $dir, smsgate_norm($phone, $wid), mb_substr($body, 0, $dir === 'in' ? 10000 : 2000), $ext ?: null, $state, $sim, $by, $dir === 'out' ? 1 : 0, $at ?: date('Y-m-d H:i:s')]);
    return (int)db()->lastInsertId();
}

/** المحادثات: آخر رسالة لكل رقم + عدد غير المقروء */
function smsgate_threads(int $wid, int $limit = 200): array
{
    $st = db()->prepare("SELECT m.phone, m.body, m.direction, m.state, m.created_at, x.unread, x.total FROM sms_gate_messages m
        JOIN (SELECT phone, MAX(CONCAT(created_at, LPAD(id, 12, '0'))) k, SUM(direction = 'in' AND seen = 0) unread, COUNT(*) total FROM sms_gate_messages WHERE workspace_id = ? GROUP BY phone) x ON m.id = CAST(SUBSTRING(x.k, 20) AS UNSIGNED)
        ORDER BY x.k DESC LIMIT " . (int)$limit);
    $st->execute([$wid]);
    return $st->fetchAll();
}

function smsgate_thread(int $wid, string $phone, int $limit = 300): array
{
    $st = db()->prepare('SELECT * FROM (SELECT * FROM sms_gate_messages WHERE workspace_id = ? AND phone = ? ORDER BY created_at DESC, id DESC LIMIT ' . (int)$limit . ') t ORDER BY created_at, id');
    $st->execute([$wid, smsgate_norm($phone, $wid)]);
    db()->prepare("UPDATE sms_gate_messages SET seen = 1 WHERE workspace_id = ? AND phone = ? AND direction = 'in' AND seen = 0")->execute([$wid, smsgate_norm($phone, $wid)]);
    return $st->fetchAll();
}
