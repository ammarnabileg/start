<?php
/**
 * بعد الإرسال: قبول Microsoft للطلب لا يعني أن الرسالة خرجت. نبحث عن نسختها في «المرسلة»، وعن إشعار رفضها في «الوارد».
 * قراءة فقط: لا تُعاد أي رسالة ولا يُحفظ منها شيء.
 */
const ML_CLASS = 'String 0x001A'; // PidTagMessageClass

/** ok وُجدت نسختها، ndr عادت، none لم تظهر بعد. $sent و$in صفوف Microsoft كما هي */
function ml_judge(array $sent, array $in, string $su, string $to, int $t0): string
{
    $n = function ($s) { return mb_strtolower(trim((string)preg_replace('/^(?:\s*(?:re|fw|fwd|رد|إعادة توجيه)\s*:)+/iu', '', trim((string)preg_replace('/\s+/u', ' ', (string)$s))))); }; $su = $n($su); $ok = false;
    foreach ($sent as $x) {
        if ((int)strtotime((string)($x['sentDateTime'] ?? '')) < $t0 - 60 || ($su !== '' && $n($x['subject'] ?? '') !== $su)) continue;
        foreach (['toRecipients', 'ccRecipients', 'bccRecipients'] as $k) foreach ((array)($x[$k] ?? []) as $a) if (strcasecmp((string)($a['emailAddress']['address'] ?? ''), $to) === 0) $ok = true;
    }
    foreach ($in as $x) {
        if ((int)strtotime((string)($x['receivedDateTime'] ?? '')) < $t0 - 60) continue; $c = ''; foreach ((array)($x['singleValueExtendedProperties'] ?? []) as $p) if (strcasecmp((string)($p['id'] ?? ''), ML_CLASS) === 0) $c = (string)($p['value'] ?? '');
        if (preg_match('/^REPORT\..*\.NDR$/i', $c) && $su !== '' && mb_strpos(mb_strtolower((string)preg_replace('/\s+/u', ' ', (string)($x['subject'] ?? ''))), $su) !== false) return 'ndr';
    }
    return $ok ? 'ok' : 'none';
}
/** ['st' => الحالة، 'at' => البريد الذي حُفظت فيه النسخة] */
function ml_check(array $bx, string $su, string $to, int $t0): array
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || $t0 < time() - 900 || $t0 > time() + 60) throw new RuntimeException(t('طلب غير صحيح.'));
    $b = uc_mail_get($bx['id'], $bx['em']); $r = uc_ms_root($b); $f = rawurlencode(gmdate('Y-m-d\TH:i:s\Z', $t0 - 60));
    $s = '/mailFolders/sentitems/messages?$top=25&$select=subject,sentDateTime,toRecipients,ccRecipients,bccRecipients&$orderby=sentDateTime%20desc&$filter=sentDateTime%20ge%20' . $f;
    $rq = ['s' => $r . $s, 'i' => $r . '/mailFolders/inbox/messages?$top=25&$select=subject,receivedDateTime&$orderby=receivedDateTime%20desc&$filter=receivedDateTime%20ge%20' . $f . '&$expand=' . rawurlencode("singleValueExtendedProperties(\$filter=id eq '" . ML_CLASS . "')")];
    if (!empty($b['via'])) $rq['v'] = '/me' . $s; // Microsoft قد تحفظ النسخة عند الحساب الذي يرسل باسم الصندوق المشترك
    $o = mn_batch($bx, $rq); if (!isset($o['s'])) return ['st' => 'err']; $l = function (string $k) use ($o): array { return (array)($o[$k]['value'] ?? []); };
    $st = ml_judge($l('s'), $l('i'), $su, $to, $t0); if ($st === 'none' && isset($o['v']) && ml_judge($l('v'), [], $su, $to, $t0) === 'ok') return ['st' => 'ok', 'at' => (string)$b['via']];
    return ['st' => $st, 'at' => $bx['em']];
}
