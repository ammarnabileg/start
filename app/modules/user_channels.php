<?php
/** قنوات التواصل الشخصية لكل مستخدم: إيميله (SMTP) وواتسابه (Evolution API، جلسة لكل مستخدم) */

function uc_mail_presets(): array
{
    return [
        'gmail' => ['label' => 'Gmail / Google Workspace', 'host' => 'smtp.gmail.com', 'port' => 465, 'secure' => 'ssl', 'help' => t('فعّل التحقق بخطوتين في حساب Google، ثم أنشئ «كلمة مرور للتطبيقات» من myaccount.google.com/apppasswords والصقها هنا.')],
        'outlook' => ['label' => 'Outlook / Microsoft 365', 'host' => 'smtp.office365.com', 'port' => 587, 'secure' => 'tls', 'help' => t('استخدم إيميلك وكلمة سره. إن كان التحقق بخطوتين مفعّلًا فأنشئ «كلمة مرور للتطبيق» من إعدادات أمان حساب Microsoft.')],
        'zoho' => ['label' => 'Zoho Mail', 'host' => 'smtp.zoho.com', 'port' => 465, 'secure' => 'ssl', 'help' => t('استخدم إيميلك وكلمة مرور تطبيق من إعدادات أمان Zoho.')],
        'custom' => ['label' => t('خادم آخر (SMTP)'), 'host' => '', 'port' => 587, 'secure' => 'tls', 'help' => t('اطلب بيانات SMTP من مسؤول البريد في شركتك.')],
    ];
}

function uc_mail_get(int $uid): ?array
{
    $j = json_decode((string)decrypt_secret((string)setting('uc_mail_' . $uid, '')), true);
    return is_array($j) && !empty($j['host']) ? $j : null;
}

function uc_mail_config(int $uid): ?array
{
    $m = uc_mail_get($uid); if (!$m) return null;
    return ['host' => $m['host'], 'port' => (int)$m['port'], 'secure' => $m['secure'], 'user' => $m['user'], 'pass' => $m['pass'], 'from' => $m['email'], 'from_name' => $m['name'] ?? '', 'scope' => 'user'];
}

/** إرسال من إيميل المستخدم الشخصي. $cc: قائمة إيميلات */
function uc_mail_send(int $uid, string $to, string $subject, string $html, array $cc = []): void
{
    $c = uc_mail_config($uid); if (!$c) throw new MailException(t('اربط إيميلك من «حسابي» أولًا.'));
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
function uc_wa_instance(int $uid): string { return 'aipush_u' . $uid; }

function uc_wa_api(string $method, string $path, ?array $body = null, ?string $key = null): array
{
    $url = rtrim((string)setting('wa_agent_url', ''), '/'); $key = $key ?? decrypt_secret((string)setting('wa_evo_global', ''));
    if ($url === '' || $key === '') throw new RuntimeException(t('ربط واتساب الشخصي غير مفعّل على المنصة بعد.'));
    $ch = net_curl_init($url . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => ['apikey: ' . $key, 'Content-Type: application/json']]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    $raw = curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $d = json_decode((string)$raw, true);
    if ($st < 200 || $st >= 300) throw new RuntimeException('WhatsApp ' . $st . ': ' . mb_substr((string)$raw, 0, 200));
    return is_array($d) ? $d : [];
}

/** يبدأ الربط ويرجع صورة QR (base64) أو 'open' لو متصل */
function uc_wa_connect(int $uid): array
{
    $inst = uc_wa_instance($uid);
    try { $s = uc_wa_api('GET', '/instance/connectionState/' . $inst); if (($s['instance']['state'] ?? '') === 'open') return ['state' => 'open']; }
    catch (Throwable $e) { uc_wa_api('POST', '/instance/create', ['instanceName' => $inst, 'qrcode' => true, 'integration' => 'WHATSAPP-BAILEYS']); }
    $q = uc_wa_api('GET', '/instance/connect/' . $inst);
    return ['state' => 'qr', 'qr' => (string)($q['base64'] ?? ''), 'code' => (string)($q['pairingCode'] ?? '')];
}

function uc_wa_state(int $uid): array
{
    try { $s = uc_wa_api('GET', '/instance/connectionState/' . uc_wa_instance($uid)); $st = (string)($s['instance']['state'] ?? 'close'); }
    catch (Throwable $e) { return ['state' => 'none']; }
    $num = '';
    if ($st === 'open') { try { foreach (uc_wa_api('GET', '/instance/fetchInstances?instanceName=' . uc_wa_instance($uid)) as $i) { $num = preg_replace('/\D+/', '', (string)($i['ownerJid'] ?? $i['instance']['owner'] ?? '')); break; } } catch (Throwable $e) {} 
        if ($num !== '') save_setting('uc_wa_num_' . $uid, $num); }
    return ['state' => $st, 'number' => $num ?: (string)setting('uc_wa_num_' . $uid, '')];
}

function uc_wa_disconnect(int $uid): void
{
    $inst = uc_wa_instance($uid);
    try { uc_wa_api('DELETE', '/instance/logout/' . $inst); } catch (Throwable $e) {}
    try { uc_wa_api('DELETE', '/instance/delete/' . $inst); } catch (Throwable $e) {}
    save_setting('uc_wa_num_' . $uid, '');
}

function uc_wa_send(int $uid, string $phone, string $text): void
{
    $n = preg_replace('/\D+/', '', $phone); if (strlen($n) < 8) throw new RuntimeException(t('رقم واتساب غير صحيح.'));
    uc_wa_api('POST', '/message/sendText/' . uc_wa_instance($uid), ['number' => $n, 'text' => $text]);
}
