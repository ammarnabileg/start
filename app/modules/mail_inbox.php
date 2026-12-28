<?php
/** «بريدي»: عرض الوارد من بريد Microsoft المربوط بحساب المستخدم نفسه. قراءة فقط: لا يُحفظ شيء ولا تتغير حالة أي رسالة */

const MI_PAGE = 25;

/** صناديق Microsoft التي سمح صاحبها بقراءتها */
function mi_boxes(int $uid): array
{
    return array_values(array_filter(uc_mail_all($uid), function ($m) { return ($m['type'] ?? '') === 'ms' && stripos((string)($m['scope'] ?? ''), 'Mail.Read') !== false; }));
}

/** بداية الفترة ونهايتها بتوقيت الشركة: [من، إلى] بتوقيت UTC كما تطلبه Microsoft */
function mi_range(string $r): array
{
    $z = new DateTimeZone(site_timezone()); $a = new DateTime('today', $z); $b = new DateTime('tomorrow', $z);
    if ($r === 'yesterday') { $a->modify('-1 day'); $b->modify('-1 day'); } elseif ($r === 'week') $a->modify('-6 days');
    $u = new DateTimeZone('UTC');
    return [$a->setTimezone($u)->format('Y-m-d\TH:i:s\Z'), $b->setTimezone($u)->format('Y-m-d\TH:i:s\Z')];
}

/** نداء قراءة، ورسالة واضحة بدل رد Microsoft الخام */
function mi_get(int $uid, string $em, string $path): array
{
    try { return uc_ms_graph('GET', $path, uc_ms_access($uid, $em)); }
    catch (Throwable $e) {
        $m = $e->getMessage();
        if (preg_match('/^Microsoft (401|403)|AADSTS|invalid_grant/', $m)) throw new RuntimeException(t('انتهى ربط بريدك مع Microsoft. أعد ربطه من «حسابي».'));
        if (strpos($m, 'Microsoft 404') === 0) throw new RuntimeException(t('لم نجد هذه الرسالة. ربما نُقلت أو حُذفت.'));
        if (strpos($m, 'Microsoft 429') === 0) throw new RuntimeException(t('طلبات كثيرة على Microsoft. انتظر دقيقة ثم حاول مرة أخرى.'));
        if (preg_match('/^Microsoft \d+/', $m)) throw new RuntimeException(t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.'));
        throw $e;
    }
}

function mi_who(array $x): array
{
    $a = (array)($x['emailAddress'] ?? []); $e = (string)($a['address'] ?? '');
    return ['n' => (string)($a['name'] ?? '') ?: $e, 'e' => $e];
}

function mi_list(int $uid, string $em, string $r, int $skip): array
{
    [$a, $b] = mi_range($r);
    $j = mi_get($uid, $em, '/me/mailFolders/inbox/messages?$count=true&$top=' . MI_PAGE . '&$skip=' . $skip . '&$orderby=receivedDateTime%20desc&$select=id,subject,from,receivedDateTime,bodyPreview,isRead,hasAttachments&$filter=' . rawurlencode("receivedDateTime ge $a and receivedDateTime lt $b"));
    $o = [];
    foreach ((array)($j['value'] ?? []) as $x) {
        $d = (string)($x['receivedDateTime'] ?? '');
        $o[] = ['id' => (string)$x['id'], 's' => (string)($x['subject'] ?? ''), 'f' => mi_who((array)($x['from'] ?? [])), 'p' => mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)($x['bodyPreview'] ?? ''))), 0, 180), 'd' => fmt_date($d, 'd/m/Y'), 't' => fmt_date($d, 'h:i A'), 'u' => empty($x['isRead']), 'a' => !empty($x['hasAttachments'])];
    }
    return ['items' => $o, 'total' => max((int)($j['@odata.count'] ?? 0), $skip + count($o)), 'next' => isset($j['@odata.nextLink']) ? $skip + MI_PAGE : 0];
}

/** نص الرسالة كما هو: يُعرض في إطار معزول بلا سكربتات. نحذف ما قد ينقل الإطار إلى موقع آخر */
function mi_clean(string $h): string
{
    $h = (string)preg_replace('#<(script|iframe|object|embed|form)\b[^>]*>.*?</\1\s*>#si', '', $h);
    $h = (string)preg_replace('#</?(script|iframe|object|embed|form|meta|base|link|frame|frameset)\b[^>]*>#i', '', $h);
    return (string)preg_replace('#(<(?:a|area)\b[^>]*?)\starget\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '$1', $h);
}

function mi_open(int $uid, string $em, string $id): array
{
    if (!preg_match('~^[A-Za-z0-9_\-=+/]{10,800}$~', $id)) throw new RuntimeException(t('لم نجد هذه الرسالة. ربما نُقلت أو حُذفت.'));
    $p = '/me/messages/' . rawurlencode($id);
    $x = mi_get($uid, $em, $p . '?$select=subject,from,toRecipients,ccRecipients,receivedDateTime,body,hasAttachments,webLink'); $at = [];
    if (!empty($x['hasAttachments'])) foreach ((array)(mi_get($uid, $em, $p . '/attachments?$select=name,size,isInline&$top=30')['value'] ?? []) as $f) if (empty($f['isInline'])) $at[] = ['n' => (string)($f['name'] ?? ''), 'k' => max(1, (int)round(((int)($f['size'] ?? 0)) / 1024))];
    $html = strtolower((string)($x['body']['contentType'] ?? '')) === 'html'; $b = (string)($x['body']['content'] ?? '');
    $w = (string)($x['webLink'] ?? '');
    return ['s' => (string)($x['subject'] ?? ''), 'f' => mi_who((array)($x['from'] ?? [])), 'to' => array_map('mi_who', (array)($x['toRecipients'] ?? [])), 'cc' => array_map('mi_who', (array)($x['ccRecipients'] ?? [])),
        'd' => fmt_date((string)($x['receivedDateTime'] ?? ''), 'd/m/Y h:i A'), 'b' => $html ? mi_clean($b) : '<div style="white-space:pre-wrap">' . e($b) . '</div>', 'at' => $at, 'w' => preg_match('~^https://outlook\.(office|office365|live)\.com/~', $w) ? $w : ''];
}
