<?php
/** صفحة البريد: وارد بريد Microsoft الشخصي لصاحبه وحده، والبريد المشترك لكل أعضاء الشركة، والإرسال والرد منهما. لا يُحفظ أي بريد في المنصة */

const MI_PAGE = 25;

/** صناديق Microsoft التي سمح صاحبها بقراءتها */
function mi_boxes(int $uid): array
{
    return array_values(array_filter(uc_mail_all($uid), function ($m) { return ($m['type'] ?? '') === 'ms' && stripos((string)($m['scope'] ?? ''), 'Mail.Read') !== false; }));
}

/** ما يراه المستخدم في الشركة المفتوحة: المشترك وبريده الشخصي. k تميّز بينهما ولو كان العنوان نفسه */
function mi_all(int $uid, int $wid): array
{
    $o = []; foreach ([$uid => false] + ($wid > 0 ? [uc_shared_id($wid) => true] : []) as $id => $sh) foreach (mi_boxes($id) as $m) $o[] = ['id' => $id, 'em' => (string)$m['email'], 'sh' => $sh, 'k' => ($sh ? 's' : '') . uc_mail_key((string)$m['email'])];
    return $o;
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
        if (preg_match('/^Microsoft (401|403)|AADSTS|invalid_grant/', $m)) throw new RuntimeException($uid < 0 ? t('انتهى ربط هذا البريد المشترك مع Microsoft. اطلب من مسؤول الشركة إعادة إضافته من «التكاملات».') : t('انتهى ربط بريدك مع Microsoft. أعد ربطه من «حسابي».'));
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
    $j = mi_get($uid, $em, uc_ms_root(uc_mail_get($uid, $em)) . '/mailFolders/inbox/messages?$count=true&$top=' . MI_PAGE . '&$skip=' . $skip . '&$orderby=receivedDateTime%20desc&$select=id,subject,from,receivedDateTime,bodyPreview,isRead,hasAttachments,conversationId&$filter=' . rawurlencode("receivedDateTime ge $a and receivedDateTime lt $b"));
    $o = [];
    foreach ((array)($j['value'] ?? []) as $x) {
        $d = (string)($x['receivedDateTime'] ?? '');
        $o[] = ['id' => (string)$x['id'], 'ck' => ms_key($em, (string)($x['conversationId'] ?? '')), 's' => (string)($x['subject'] ?? ''), 'f' => mi_who((array)($x['from'] ?? [])), 'p' => mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)($x['bodyPreview'] ?? ''))), 0, 180), 'd' => fmt_date($d, 'd/m/Y'), 't' => fmt_date($d, 'h:i A'), 'u' => empty($x['isRead']), 'a' => !empty($x['hasAttachments'])];
    }
    $nc = ms_counts((int)ws('id'), $uid, array_column($o, 'ck')); foreach ($o as $i => $x) { $o[$i]['nc'] = $nc[$x['ck']] ?? 0; }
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
    $p = uc_ms_root(uc_mail_get($uid, $em)) . '/messages/' . rawurlencode($id);
    $x = mi_get($uid, $em, $p . '?$select=subject,from,toRecipients,ccRecipients,receivedDateTime,body,hasAttachments,webLink,conversationId'); $at = [];
    if (!empty($x['hasAttachments'])) foreach ((array)(mi_get($uid, $em, $p . '/attachments?$select=name,size,isInline&$top=30')['value'] ?? []) as $f) if (empty($f['isInline'])) $at[] = ['n' => (string)($f['name'] ?? ''), 'k' => max(1, (int)round(((int)($f['size'] ?? 0)) / 1024))];
    $html = strtolower((string)($x['body']['contentType'] ?? '')) === 'html'; $b = (string)($x['body']['content'] ?? '');
    $w = (string)($x['webLink'] ?? ''); $fr = mi_who((array)($x['from'] ?? [])); $ck = ms_key($em, (string)($x['conversationId'] ?? '')); $ld = strcasecmp($fr['e'], $em) === 0 ? null : ms_lead($fr['e']);
    return ['ck' => $ck, 'notes' => ms_notes((int)ws('id'), $uid, $ck), 'lead' => $ld, 'sig' => !$ld && can('crm.view') && strcasecmp($fr['e'], $em) !== 0 && filter_var($fr['e'], FILTER_VALIDATE_EMAIL) ? ms_sig($fr['n'], $fr['e'], $html ? vi_html_text($b) : $b) : null, 's' => (string)($x['subject'] ?? ''), 'f' => mi_who((array)($x['from'] ?? [])), 'to' => array_map('mi_who', (array)($x['toRecipients'] ?? [])), 'cc' => array_map('mi_who', (array)($x['ccRecipients'] ?? [])),
        'd' => fmt_date((string)($x['receivedDateTime'] ?? ''), 'd/m/Y h:i A'), 'b' => $html ? mi_clean($b) : '<div style="white-space:pre-wrap">' . e($b) . '</div>', 'at' => $at, 'w' => preg_match('~^https://outlook\.(office|office365|live)\.com/~', $w) ? $w : ''];
}

const MI_ATT = 3 * 1024 * 1024; // حد Microsoft للمرفقات داخل الطلب الواحد

/** عناوين مفصولة بفاصلة أو مسافة. عنوان غير صحيح يوقف الإرسال بدل تجاهله */
function mi_addrs(string $s): array
{
    $o = []; foreach (preg_split('/[\s,;،؛]+/u', trim($s), -1, PREG_SPLIT_NO_EMPTY) as $a) { if (!filter_var($a, FILTER_VALIDATE_EMAIL)) throw new RuntimeException(t('هذا العنوان غير صحيح: %s', mb_substr($a, 0, 80))); $o[mb_strtolower($a)] = $a; }
    return array_values($o);
}

/** إرسال رسالة جديدة، أو رد على $re (وللجميع إن كان $all) */
function mi_send(int $uid, string $em, array $p, array $files): void
{
    $re = (string)($p['re'] ?? ''); $txt = trim(str_replace("\r", '', (string)($p['body'] ?? ''))); $sub = trim((string)preg_replace('/\s+/u', ' ', (string)($p['subject'] ?? '')));
    $rc = function (array $l) { return array_map(function ($a) { return ['emailAddress' => ['address' => $a]]; }, $l); };
    if ($txt === '' && !$files) throw new RuntimeException(t('اكتب نص الرسالة.'));
    if (mb_strlen($txt) > 50000) throw new RuntimeException(t('نص الرسالة طويل جدًا.'));
    $html = '<div dir="auto" style="font-family:Arial,Tahoma,sans-serif;font-size:14px;line-height:1.7">' . nl2br(e($txt), false) . '</div>'; $box = uc_mail_get($uid, $em); $root = uc_ms_root($box); $msg = []; $path = $root . '/sendMail'; $alt = null;
    if ($re !== '') {
        if (!preg_match('~^[A-Za-z0-9_\-=+/]{10,800}$~', $re)) throw new RuntimeException(t('لم نجد هذه الرسالة. ربما نُقلت أو حُذفت.'));
        $path = $root . '/messages/' . rawurlencode($re); $x = mi_get($uid, $em, $path . '?$select=subject,from,replyTo,toRecipients,ccRecipients,receivedDateTime,body'); $f = mi_who((array)($x['from'] ?? [])); $b = (string)($x['body']['content'] ?? '');
        $b = strtolower((string)($x['body']['contentType'] ?? '')) === 'html' ? (string)preg_replace('#</?(html|head|body)\b[^>]*>#i', '', mi_clean($b)) : nl2br(e($b), false);
        $html .= '<br><div dir="auto" style="color:#555;font-size:13px">' . e($f['n'] . ' <' . $f['e'] . '> · ' . fmt_date((string)($x['receivedDateTime'] ?? ''), 'd/m/Y h:i A')) . '</div><blockquote style="margin:8px 0;padding-inline-start:12px;border-inline-start:2px solid #ccc">' . $b . '</blockquote>'; // Microsoft لا تضيف الرسالة الأصلية حين نرسل النص بأنفسنا
        if (!empty($box['via'])) { // إن رفضت Microsoft «الرد» على Shared mailbox أرسلناه رسالةً عادية إلى المستلمين أنفسهم
            $ad = function ($l) use ($em) { $o = []; foreach ((array)$l as $a) { $e = mi_who((array)$a)['e']; if (filter_var($e, FILTER_VALIDATE_EMAIL) && strcasecmp($e, $em) !== 0) $o[mb_strtolower($e)] = $e; } return $o; };
            $t1 = $ad($x['replyTo'] ?? []) ?: $ad([$x['from'] ?? []]); $c1 = empty($p['all']) ? [] : array_diff_key($ad($x['toRecipients'] ?? []) + $ad($x['ccRecipients'] ?? []), $t1); $s0 = (string)($x['subject'] ?? '');
            if ($t1) $alt = ['subject' => preg_match('/^\s*(re|رد)\s*:/iu', $s0) ? $s0 : 'RE: ' . $s0, 'toRecipients' => $rc(array_values($t1)), 'ccRecipients' => $rc(array_values($c1))];
        }
        $path .= empty($p['all']) ? '/reply' : '/replyAll';
    } else {
        $to = mi_addrs((string)($p['to'] ?? '')); $cc = array_values(array_udiff(mi_addrs((string)($p['cc'] ?? '')), $to, 'strcasecmp'));
        if (!$to) throw new RuntimeException(t('اكتب عنوان المستلم.')); if (count($to) + count($cc) > 50) throw new RuntimeException(t('الحد الأقصى 50 مستلمًا في الرسالة.'));
        if ($sub === '') throw new RuntimeException(t('اكتب عنوان الرسالة.'));
        $msg = ['subject' => mb_substr($sub, 0, 250), 'toRecipients' => $rc($to), 'ccRecipients' => $rc($cc)];
    }
    $msg['body'] = ['contentType' => 'HTML', 'content' => $html]; $n = 0;
    foreach ($files as $f) {
        if (($n += (int)$f['size']) > MI_ATT) throw new RuntimeException(t('مجموع المرفقات أكبر من 3 ميجابايت. أزل بعضها ثم أعد الإرسال.'));
        $msg['attachments'][] = ['@odata.type' => '#microsoft.graph.fileAttachment', 'name' => $f['name'], 'contentType' => 'application/octet-stream', 'contentBytes' => base64_encode((string)file_get_contents($f['tmp']))];
    }
    $tok = uc_ms_access($uid, $em); $msg += uc_ms_from($box);
    try {
        try { uc_ms_graph('POST', $path, $tok, $re !== '' ? ['message' => $msg] : ['message' => $msg, 'saveToSentItems' => true]); }
        catch (Throwable $e) { if (!$alt || !preg_match('/^Microsoft (400|403)/', $e->getMessage())) throw $e; uc_ms_graph('POST', $root . '/sendMail', $tok, ['message' => $alt + $msg, 'saveToSentItems' => true]); } // رفض صريح: لم تُرسل بعد
    }
    catch (Throwable $e) {
        $m = $e->getMessage(); $c = preg_match('/^Microsoft (\d+)/', $m, $k) ? (int)$k[1] : -1; error_log('mi_send: Microsoft ' . $c);
        if ($c === 0 || $c >= 500) throw new RuntimeException(t('انقطع الاتصال أثناء الإرسال، وقد تكون الرسالة أُرسلت. راجع «العناصر المرسلة» في Outlook قبل أن تعيد الإرسال.'), 1);
        if ($c === 403 && !empty($box['via'])) throw new RuntimeException(t('الحساب %s لا يملك صلاحية Send as على هذا البريد. اطلبها من مسؤول Microsoft 365.', (string)$box['via']));
        if ($c === 401 || $c === 403) throw new RuntimeException(t('لا تسمح Microsoft بالإرسال من هذا البريد. أعد ربطه ثم حاول مرة أخرى.'));
        if ($c === 429) throw new RuntimeException(t('طلبات كثيرة على Microsoft. انتظر دقيقة ثم حاول مرة أخرى.'));
        if ($c > 0) throw new RuntimeException(t('رفضت Microsoft الرسالة. راجع العناوين والمرفقات ثم حاول مرة أخرى.')); throw $e;
    }
}
