<?php
/**
 * رقمي من موبايل أندرويد: تكامل مع تطبيق SMS Gateway for Android المفتوح المصدر (Apache-2.0)
 * https://github.com/capcom6/android-sms-gateway - الموبايل اللي فيه الخط بيبعت ويستقبل الرسايل،
 * والمنصة بتكلمه عن طريق سحابة التطبيق (api.sms-gate.app) أو سيرفر خاص.
 */

class SmsGateException extends Exception {}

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
        $GLOBALS['smsgate_pin'] = [$hh . ':' . ((int)parse_url($u, PHP_URL_PORT) ?: 443) . ':' . $ips[0]];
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
        CURLOPT_USERPWD => trim((string)$c['user']) . ':' . (string)$c['pass'], CURLOPT_HTTPHEADER => $h,
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($raw === false) throw new SmsGateException(t('مش قادرين نوصل لسيرفر الرسايل: %s', $cerr));
    $j = json_decode((string)$raw, true);
    if ($code === 401 || $code === 403) throw new SmsGateException(t('اسم المستخدم أو كلمة السر غلط. انسخهم تاني من التطبيق.'));
    if ($code >= 400) throw new SmsGateException(t('سيرفر الرسايل رد بخطأ (%s): %s', $code, is_array($j) ? (string)($j['message'] ?? $j['error'] ?? '') : mb_substr((string)$raw, 0, 200)));
    return is_array($j) ? $j : [];
}

/** يبعت SMS من رقمك - يرجع الـ id بتاع الرسالة عند التطبيق */
function smsgate_send(array $c, string $to, string $text): array
{
    $body = ['textMessage' => ['text' => $text], 'phoneNumbers' => [$to], 'withDeliveryReport' => true];
    $sim = (int)($c['sim'] ?? 0);
    if ($sim >= 1 && $sim <= 3) $body['simNumber'] = $sim;
    return smsgate_request($c, 'POST', '/messages', $body);
}

/** رابط الويبهوك الخاص بالشركة دي (بتوكن سري) */
function smsgate_hook_url(array $c): string
{
    $tok = (string)($c['_settings']['hook_token'] ?? '');
    if ($tok === '') {
        $tok = bin2hex(random_bytes(16));
        $set = $c['_settings']; $set['hook_token'] = $tok;
        db()->prepare('UPDATE connectors SET settings = ? WHERE id = ? AND workspace_id = ?')->execute([json_encode($set), (int)$c['_id'], (int)ws('id')]);
    }
    return base_url() . '/index.php?' . http_build_query(['p' => 'smsgate_hook', 'w' => (int)ws('id'), 't' => $tok]);
}

/** يسجّل الويبهوكات على التطبيق (استقبال + حالة الإرسال). بيمسح القديم اللي على نفس الرابط الأول */
function smsgate_register_hooks(array $c): int
{
    $url = smsgate_hook_url($c);
    foreach ((array)smsgate_request($c, 'GET', '/webhooks') as $w) {
        if (is_array($w) && (function ($wu) { parse_str((string)parse_url($wu, PHP_URL_QUERY), $q); return ($q['p'] ?? '') === 'smsgate_hook' && (int)($q['w'] ?? 0) === (int)ws('id'); })((string)($w['url'] ?? '')) && !empty($w['id'])) smsgate_request($c, 'DELETE', '/webhooks/' . rawurlencode((string)$w['id']));
    }
    $n = 0;
    foreach (['sms:received', 'sms:sent', 'sms:delivered', 'sms:failed'] as $ev) { smsgate_request($c, 'POST', '/webhooks', ['url' => $url, 'event' => $ev]); $n++; }
    return $n;
}

function smsgate_norm(string $phone, ?int $wid = null): string
{
    if (preg_match('/\p{L}/u', $phone)) return mb_substr(trim($phone), 0, 40); // مرسل بالاسم
    $p = preg_replace('/[^\d+]/', '', $phone);
    if ($p === '') return '';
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
        ->execute([$wid, $dir, smsgate_norm($phone, $wid), mb_substr($body, 0, 2000), $ext ?: null, $state, $sim, $by, $dir === 'out' ? 1 : 0, $at ?: date('Y-m-d H:i:s')]);
    return (int)db()->lastInsertId();
}

/** المحادثات: آخر رسالة لكل رقم + عدد غير المقروء */
function smsgate_threads(int $wid, int $limit = 200): array
{
    $st = db()->prepare("SELECT m.phone, m.body, m.direction, m.state, m.created_at, x.unread, x.total FROM sms_gate_messages m
        JOIN (SELECT phone, MAX(id) mid, SUM(direction = 'in' AND seen = 0) unread, COUNT(*) total FROM sms_gate_messages WHERE workspace_id = ? GROUP BY phone) x ON x.mid = m.id
        ORDER BY m.id DESC LIMIT " . (int)$limit);
    $st->execute([$wid]);
    return $st->fetchAll();
}

function smsgate_thread(int $wid, string $phone, int $limit = 300): array
{
    $st = db()->prepare('SELECT * FROM (SELECT * FROM sms_gate_messages WHERE workspace_id = ? AND phone = ? ORDER BY id DESC LIMIT ' . (int)$limit . ') t ORDER BY id');
    $st->execute([$wid, smsgate_norm($phone, $wid)]);
    db()->prepare("UPDATE sms_gate_messages SET seen = 1 WHERE workspace_id = ? AND phone = ? AND direction = 'in' AND seen = 0")->execute([$wid, smsgate_norm($phone, $wid)]);
    return $st->fetchAll();
}
