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
        if (($w = uc_ms_why($e)) !== '') throw new RuntimeException($w);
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

const MI_FOLDERS = ['inbox', 'sentitems', 'drafts', 'archive', 'junkemail', 'deleteditems'];
const MI_IDRX = '~^[A-Za-z0-9_\-=+/]{10,800}$~';

/** يوم من حقل التاريخ إلى بداية اليوم أو نهايته بتوقيت الشركة */
function mi_bound(string $v, bool $end): string
{
    if ($v === '') return ''; $d = DateTime::createFromFormat('!Y-m-d', $v, new DateTimeZone(site_timezone())); if (!$d || $d->format('Y-m-d') !== $v) throw new RuntimeException(t('اختر تاريخًا صحيحًا.'));
    if ($end) $d->modify('+1 day'); return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
}

/** قائمة مجلد أو نتيجة بحث. $f: r الفترة، fo المجلد، q البحث، from وto التاريخ، u غير المقروء، a بمرفقات */
const MI_SEL = 'id,subject,from,toRecipients,ccRecipients,bccRecipients,receivedDateTime,bodyPreview,isRead,isDraft,hasAttachments,conversationId';
function mi_list(int $uid, string $em, array $f, string $skip, int $top = MI_PAGE): array
{
    $g = function (string $k, int $n = 120) use ($f): string { return is_string($f[$k] ?? null) ? trim(mb_substr($f[$k], 0, $n)) : ''; };
    $fo = in_array($g('fo'), MI_FOLDERS, true) ? $g('fo') : 'inbox'; $xf = $g('fo', 420); if (strpos($xf, 'x:') === 0 && preg_match(MN_RX, substr($xf, 2))) $fo = rawurlencode(substr($xf, 2)); $out = in_array($fo, ['sentitems', 'drafts'], true); $r = in_array($g('r'), ['yesterday', 'week', 'all'], true) ? $g('r') : 'today'; $u = $g('u') === '1'; $at = $g('a') === '1'; $big = $g('b') === '1'; $asc = $g('so') === 'old';
    $q = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/["\\\\:()<>=*]|\b(AND|OR|NOT|NEAR)\b/u', ' ', $g('q')))); if ($g('q') !== '' && mb_strlen($q) < 2) throw new RuntimeException(t('اكتب حرفين على الأقل للبحث.'));
    $a = mi_bound($g('from'), false); $b = mi_bound($g('to'), true); if ($a !== '' && $b !== '' && $a >= $b) throw new RuntimeException(t('تاريخ البداية بعد تاريخ النهاية.')); if ($a === '' && $b === '' && $q === '' && $r !== 'all') [$a, $b] = mi_range($r);
    $root = uc_ms_root(uc_mail_get($uid, $em)); $sel = '$top=' . $top . '&$select=' . MI_SEL;
    $sr = $q !== '' || $big; /* الحجم لا يُعرف إلا بالبحث */ if ($sr) { // Microsoft لا تجمع البحث مع التصفية أو الترتيب، فتُكتب الشروط داخل البحث نفسه وتأتي النتائج الأحدث أولًا
        $k = ltrim($q . ($big ? ' size>=5000000' : '')) . ($at ? ' hasattachments:true' : '') . ($g('from') !== '' ? ' received>=' . date('Y-m-d', strtotime($g('from') . ' -1 day')) : '') . ($g('to') !== '' ? ' received<=' . date('Y-m-d', strtotime($g('to') . ' +1 day')) : '');
        $path = $root . ($g('fo') === 'any' ? '' : '/mailFolders/' . $fo) . '/messages?' . $sel . '&$search=' . rawurlencode('"' . $k . '"') . (strlen($skip) > 1 && strlen($skip) < 3000 && $skip[0] === 't' ? '&$skiptoken=' . rawurlencode(substr($skip, 1)) : '');
    } else {
        $w = []; if ($a !== '' || $u || $at || $b !== '') $w[] = 'receivedDateTime ge ' . ($a ?: '1970-01-01T00:00:00Z'); if ($b !== '') $w[] = 'receivedDateTime lt ' . $b; if ($u) $w[] = 'isRead eq false'; if ($at) $w[] = 'hasAttachments eq true';
        $path = $root . '/mailFolders/' . $fo . '/messages?$count=true&' . $sel . '&$skip=' . max(0, min(5000, (int)$skip)) . '&$orderby=receivedDateTime%20' . ($asc ? 'asc' : 'desc') . ($w ? '&$filter=' . rawurlencode(implode(' and ', $w)) : '');
    }
    $j = mi_get($uid, $em, $path); $l = [];
    foreach ((array)($j['value'] ?? []) as $x) {
        $d = (string)($x['receivedDateTime'] ?? ''); if ($sr && (($u && !empty($x['isRead'])) || ($at && empty($x['hasAttachments'])) || ($a !== '' && $d < $a) || ($b !== '' && $d >= $b))) continue; // البحث لا يعرف حالة القراءة، وحدود اليوم فيه ليست بتوقيت الشركة، فنطلب يومًا زائدًا من كل طرف ونقصّه هنا
        $l[] = $x;
    }
    $o = mi_mrows($l, $uid, $em, $out);
    $nx = (string)($j['@odata.nextLink'] ?? ''); $tk = $sr && preg_match('/[?&](?:\$|%24)skiptoken=([^&]+)/i', $nx, $m) ? 't' . rawurldecode($m[1]) : '';
    return ['items' => $o, 'td' => fmt_date(gmdate('Y-m-d H:i:s'), 'd/m/Y'), 'yd' => fmt_date(gmdate('Y-m-d H:i:s', time() - 86400), 'd/m/Y'), 'total' => $sr ? null : max((int)($j['@odata.count'] ?? 0), (int)$skip + count($o)), 'next' => $sr ? $tk : ($nx !== '' ? (string)((int)$skip + $top) : '')];
}
/** صفوف القائمة: المرسل والمعاينة وما وُضع على المحادثة من علامات */
function mi_mrows(array $l, int $uid, string $em, bool $out): array
{
    $o = []; foreach ($l as $x) {
        $d = (string)($x['receivedDateTime'] ?? ''); $to = array_map('mi_who', (array)($x['toRecipients'] ?? [])); $fr = mi_who((array)($x['from'] ?? [])); $mine = $out || !empty($x['isDraft']) || strcasecmp($fr['e'], $em) === 0; $f1 = $mine && $to ? ['n' => implode('، ', array_column(array_slice($to, 0, 3), 'n')) . (count($to) > 3 ? ' +' . (count($to) - 3) : ''), 'e' => $to[0]['e']] : $fr;
        $o[] = ['id' => (string)$x['id'], 'ck' => ms_key($em, (string)($x['conversationId'] ?? '')), 's' => (string)($x['subject'] ?? ''), 'f' => $f1, 'to' => $mine && $to ? 1 : 0, 'dr' => !empty($x['isDraft']), 'p' => mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)($x['bodyPreview'] ?? ''))), 0, 180), 'ts' => (int)strtotime($d), 'd' => fmt_date($d, 'd/m/Y'), 't' => fmt_date($d, 'h:i A'), 'u' => empty($x['isRead']), 'a' => !empty($x['hasAttachments']), 'vd' => $vo = mpt_owner($f1['e'], $em), 'vi' => mpt_in($x, $vo['i'] ?? 0, $em)];
    }
    $mk = mk_state((int)ws('id'), $uid, (int)(current_user()['id'] ?? 0), array_column($o, 'ck')); $nc = ms_counts((int)ws('id'), $uid, array_column($o, 'ck')); $fe = array_column(array_column($o, 'f'), 'e'); $kd = mi_kinds($fe); $lc = mi_leads($fe); foreach ($o as $i => $x) { $o[$i]['as'] = $mk[$x['ck']]['as'] ?? null; $z = $mk[$x['ck']]['z'] ?? null; $o[$i]['z'] = $z && $x['ts'] <= $z[0] ? $z[1] : ''; /* رسالة جديدة في محادثة مؤجلة تظهر فورًا */ $o[$i]['nc'] = $nc[$x['ck']] ?? 0; $o[$i]['k'] = $kd[mb_strtolower($x['f']['e'])] ?? ''; $o[$i]['cl'] = $lc[mb_strtolower($x['f']['e'])] ?? 0; $o[$i]['lg'] = mi_logo($x['f']['e']); $o[$i] += mi_tag($mk[$x['ck']] ?? [], $x['ts'], (bool)$x['to']); }
    return $o;
}
/** التثبيت والتسميات والحالة. رد جديد من الطرف الآخر يعيد المحادثة المنتظرة أو المغلقة إلى مفتوحة */
function mi_tag(array $m, int $ts, bool $mine): array { $s = $m['st'] ?? null; return ['pn' => $m['pn'] ?? 0, 'lb' => $m['lb'] ?? [], 'st' => $s ? ($s[0] !== 'open' && !$mine && $ts > $s[1] ? 'open' : $s[0]) : '', 'nr' => $s && $s[0] !== 'open' && !$mine && $ts > $s[1] ? 1 : 0]; }

/** شعار محفوظ من قبل لنطاق الشركة. لا نجلب شيئًا هنا: طلب الشعار يكشف مع من يتراسل العضو */
function mi_logo(string $em): string
{
    static $m = []; $d = mo_base($em); if ($d === '') return ''; return $m[$d] = $m[$d] ?? co_logo_url(co_logo_file($d));
}

/** تصنيف العناوين: v مورد، c عميل يحق للعضو رؤيته */
function mi_kinds(array $l): array
{
    $o = array_fill_keys(array_keys(mi_leads($l)), 'c'); if (!ms_crm()) return []; foreach (array_unique(array_filter(array_map('mb_strtolower', $l))) as $e) if (ms_vendor($e)) $o[$e] = 'v'; return $o;
}
/** العناوين المسجّلة عملاء يحق للعضو رؤيتهم */
function mi_leads(array $l): array
{
    $l = array_values(array_unique(array_filter(array_map('mb_strtolower', $l)))); if (!$l || !ms_crm()) return []; $o = []; $me = (int)(current_user()['id'] ?? 0); $mg = can('crm.manage');
    $q = db()->prepare('SELECT email FROM crm_leads WHERE workspace_id = ? AND email IN (' . implode(',', array_fill(0, count($l), '?')) . ')' . ($mg ? '' : ' AND (owner_id IS NULL OR owner_id = 0 OR owner_id = ?)')); $q->execute(array_merge([(int)ws('id')], $l, $mg ? [] : [$me])); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $e) $o[mb_strtolower((string)$e)] = 1; return $o;
}

/** بقية رسائل المحادثة نفسها من كل المجلدات، الأقدم أولًا */
function mi_thread(int $uid, string $em, string $cv, string $not): array
{
    if (!preg_match(MI_IDRX, $cv)) return ['items' => []];
    $j = mi_get($uid, $em, uc_ms_root(uc_mail_get($uid, $em)) . '/messages?$top=50&$select=id,from,receivedDateTime,bodyPreview,isDraft&$filter=' . rawurlencode("conversationId eq '$cv'")); $o = []; $l = (array)($j['value'] ?? []);
    usort($l, function ($a, $b) { return strcmp((string)($a['receivedDateTime'] ?? ''), (string)($b['receivedDateTime'] ?? '')); });
    foreach ($l as $x) if (empty($x['isDraft']) && (string)$x['id'] !== $not) $o[] = ['id' => (string)$x['id'], 'n' => mi_who((array)($x['from'] ?? []))['n'], 'd' => fmt_date((string)($x['receivedDateTime'] ?? ''), 'd/m/Y h:i A'), 'p' => mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)($x['bodyPreview'] ?? ''))), 0, 160)];
    return ['items' => $o];
}

/** مرفق واحد للمعاينة أو التنزيل. الأنواع الآمنة وحدها تُعرض، وما عداها يُنزَّل */
function mi_attachment(int $uid, string $em, string $id, string $aid): void
{
    if (!preg_match(MI_IDRX, $id) || !preg_match(MI_IDRX, $aid)) throw new RuntimeException(t('لم نجد هذا المرفق.')); $p = uc_ms_root(uc_mail_get($uid, $em)) . '/messages/' . rawurlencode($id) . '/attachments/' . rawurlencode($aid);
    $h = mi_get($uid, $em, $p . '?$select=name,size,contentType'); if ((int)($h['size'] ?? 0) > 20 * 1048576) throw new RuntimeException(t('المرفق أكبر من 20 ميجابايت. افتحه في Outlook.'));
    @ini_set('memory_limit', '256M'); $x = mi_get($uid, $em, $p); if (!isset($x['contentBytes'])) throw new RuntimeException(t('هذا المرفق رسالة أو رابط. افتحه في Outlook.')); $b = (string)base64_decode((string)$x['contentBytes']); unset($x);
    $n = trim((string)preg_replace('/[\x00-\x1f\x7f"\\\\\/]+/', ' ', (string)($h['name'] ?? ''))) ?: 'file'; $ty = mi_att_type($n, $b); $dl = $ty === '' || ($_GET['dl'] ?? '') === '1';
    header('Content-Type: ' . ($ty ?: 'application/octet-stream')); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store, private'); header('Content-Length: ' . strlen($b));
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; frame-ancestors 'self'"); header('Content-Disposition: ' . ($dl ? 'attachment' : 'inline') . "; filename*=UTF-8''" . rawurlencode($n)); echo $b;
}
/** النوع من محتوى الملف لا من اسمه وحده. '' = يُنزَّل فقط */
function mi_att_type(string $n, ?string $b = null): string
{
    $x = strtolower(pathinfo($n, PATHINFO_EXTENSION)); $t = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'pdf' => 'application/pdf', 'txt' => 'text/plain; charset=utf-8', 'csv' => 'text/plain; charset=utf-8'][$x] ?? '';
    if ($t === '' || $b === null) return $t; if ($x === 'pdf') return strpos(substr($b, 0, 1024), '%PDF-') !== false ? $t : ''; if (strpos($t, 'image/') === 0) return ((@getimagesizefromstring($b) ?: [])['mime'] ?? '') === $t ? $t : ''; return $t;
}

/** نص الرسالة كما هو: يُعرض في إطار معزول بلا سكربتات. نحذف ما قد ينقل الإطار إلى موقع آخر */
function mi_clean(string $h): string
{
    $h = (string)preg_replace('#<(script|iframe|object|embed|form)\b[^>]*>.*?</\1\s*>#si', '', $h);
    $h = (string)preg_replace('#</?(script|iframe|object|embed|form|meta|base|link|frame|frameset)\b[^>]*>#i', '', $h);
    return (string)preg_replace('#(<(?:a|area)\b[^>]*?)\starget\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '$1', $h);
}

/** الصور المضمّنة في نص الرسالة (الشعارات والتواقيع): cid => صورة جاهزة للعرض. لا تتصل بأي موقع خارجي */
function mi_cid(int $uid, string $em, string $id): array
{
    if (!preg_match(MI_IDRX, $id)) return ['c' => []]; $p = uc_ms_root(uc_mail_get($uid, $em)) . '/messages/' . rawurlencode($id) . '/attachments'; $o = []; $sum = 0; $n = 0; $t0 = microtime(true);
    foreach ((array)(mi_get($uid, $em, $p . '?$select=id,name,size,isInline,contentType&$top=30')['value'] ?? []) as $f) {
        $sz = (int)($f['size'] ?? 0); if ((empty($f['isInline']) && strpos((string)($f['contentType'] ?? ''), 'image/') !== 0) || $sz > 2 * 1048576 || $sum + $sz > 6 * 1048576) continue;
        if (++$n > 12 || microtime(true) - $t0 > 20) break; $sum += $sz;
        try { $x = mi_get($uid, $em, $p . '/' . rawurlencode((string)$f['id'])); } catch (Throwable $e) { continue; } // صورة تعذّرت لا تمنع البقية
        $b = (string)base64_decode((string)($x['contentBytes'] ?? '')); $c = trim((string)($x['contentId'] ?? ''), '<> '); $ty = $b === '' ? '' : (string)((@getimagesizefromstring($b) ?: [])['mime'] ?? '');
        if ($c !== '' && in_array($ty, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp'], true)) $o[$c] = "data:$ty;base64," . base64_encode($b);
    }
    return ['c' => $o ?: new stdClass()];
}

function mi_open(int $uid, string $em, string $id): array
{
    if (!preg_match('~^[A-Za-z0-9_\-=+/]{10,800}$~', $id)) throw new RuntimeException(t('لم نجد هذه الرسالة. ربما نُقلت أو حُذفت.'));
    $p = uc_ms_root(uc_mail_get($uid, $em)) . '/messages/' . rawurlencode($id);
    $x = mi_get($uid, $em, $p . '?$select=subject,from,toRecipients,ccRecipients,receivedDateTime,body,hasAttachments,webLink,conversationId,isRead,replyTo,internetMessageHeaders'); $at = [];
    if (!empty($x['hasAttachments'])) foreach ((array)(mi_get($uid, $em, $p . '/attachments?$select=id,name,size,isInline&$top=30')['value'] ?? []) as $f) if (empty($f['isInline']) || !preg_match('/\.(png|jpe?g|gif|webp|bmp)$|^[^.]*$/i', (string)($f['name'] ?? ''))) $at[] = ['i' => (string)($f['id'] ?? ''), 'v' => (int)(mi_att_type((string)($f['name'] ?? '')) !== ''), 'n' => (string)($f['name'] ?? ''), 'k' => max(1, (int)round(((int)($f['size'] ?? 0)) / 1024))];
    $html = strtolower((string)($x['body']['contentType'] ?? '')) === 'html'; $b = (string)($x['body']['content'] ?? '');
    $w = (string)($x['webLink'] ?? ''); $fr = mi_who((array)($x['from'] ?? [])); $ck = ms_key($em, (string)($x['conversationId'] ?? '')); $ld = strcasecmp($fr['e'], $em) === 0 ? null : ms_lead($fr['e']);
    $ex = strcasecmp($fr['e'], $em) !== 0 && filter_var($fr['e'], FILTER_VALIDATE_EMAIL) && ms_crm(); $sg = $ex ? ms_sig($fr['n'], $fr['e'], $html ? vi_html_text($b) : $b) : null; $vc = $ex ? ms_vendor_card($fr['e'], $em, $sg) : null;
    $mk = mk_state((int)ws('id'), $uid, (int)(current_user()['id'] ?? 0), [$ck])[$ck] ?? [];
    return ['lg' => mi_logo($fr['e']), 'sq' => sq_with($uid, $em, array_merge([$fr['e']], array_map(function ($a) { return mi_who((array)$a)['e']; }, (array)($x['toRecipients'] ?? [])))), 'qs' => array_map('mq_card', mq_links($b)), 'ev' => (int)(stripos((string)($x['@odata.type'] ?? ''), 'eventMessage') !== false && stripos((string)$x['@odata.type'], 'eventMessageResponse') === false), 'wr' => mi_warn($x, $em), 'io' => in_array(mb_strtolower($fr['e']), mi_img_ok(), true), 'u' => isset($x['isRead']) && !$x['isRead'], 'as' => $mk['as'] ?? null, 'tg' => mi_tag($mk, (int)strtotime((string)($x['receivedDateTime'] ?? '')), strcasecmp($fr['e'], $em) === 0), 'ty' => $uid < 0 && $ck !== '' ? mk_typing((int)ws('id'), $uid, $ck, (int)(current_user()['id'] ?? 0)) : [], 'cv' => (string)($x['conversationId'] ?? ''), 'v' => $vc ? $vc + ['auto' => $uid < 0 && $vc['new'] && !$vc['seen']] : null, 'me' => strcasecmp($fr['e'], $em) === 0, 'og' => mo_card($fr['e'], $em, $fr['n']), 'co' => mo_company($fr['e'], $em, $fr['n']), 'cw' => (int)(mo_base($fr['e']) !== '' && mo_base($fr['e']) === mo_base($em)), 'ck' => $ck, 'notes' => ms_notes((int)ws('id'), $uid, $ck), 'lead' => $ld, 'sig' => !$ld || $vc ? $sg : null, 's' => (string)($x['subject'] ?? ''), 'f' => mi_who((array)($x['from'] ?? [])), 'to' => array_map('mi_who', (array)($x['toRecipients'] ?? [])), 'cc' => array_map('mi_who', (array)($x['ccRecipients'] ?? [])),
        'd' => fmt_date((string)($x['receivedDateTime'] ?? ''), 'd/m/Y h:i A'), 'b' => $html ? mi_clean($b) : '<div style="white-space:pre-wrap">' . e($b) . '</div>', 'at' => $at, 'w' => preg_match('~^https://outlook\.(office|office365|live)\.com/~', $w) ? $w : ''];
}

/** علامات الانتحال من بيانات الرسالة نفسها، بلا اتصال بأي طرف */
function mi_warn(array $x, string $em): array
{
    $f = mi_who((array)($x['from'] ?? [])); $e = mb_strtolower($f['e']); if ($e === '' || strcasecmp($e, $em) === 0) return []; $o = []; $d = (string)substr((string)strrchr($e, '@'), 1);
    foreach ((array)($x['internetMessageHeaders'] ?? []) as $h) if (strcasecmp((string)($h['name'] ?? ''), 'Authentication-Results') === 0 && preg_match('/\b(dmarc|compauth)=fail\b/i', (string)($h['value'] ?? ''))) { $o[] = t('لم يثبت أن الرسالة أُرسلت فعلًا من %s.', $d); break; }
    if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $f['n'], $m) && strcasecmp($m[0], $e) !== 0) $o[] = t('اسم المرسل يعرض بريدًا آخر غير بريده الفعلي.');
    if (strpos($d, 'xn--') !== false || preg_match('/[^\x20-\x7e]/', $d)) $o[] = t('عنوان المرسل فيه حروف قد تشبه حروف عنوان آخر.');
    $b = mo_base($e); $own = mo_base($em); $like = function (string $v): string { return strtr($v, ['rn' => 'm', 'vv' => 'w', '0' => 'o', '1' => 'l', 'i' => 'l', '5' => 's', '-' => '']); };
    if ($b !== '' && $b !== $own) { $l = array_map('strval', array_keys(ms_crm() ? (ms_vendors((int)ws('id'))['d'] ?? []) : [])); if ($own !== '') $l[] = $own; if (!in_array($b, $l, true)) foreach ($l as $v) if (strlen($v) > 6 && ($like($v) === $like($b) || (abs(strlen($v) - strlen($b)) < 2 && strlen($v) > 8 && levenshtein($v, $b) === 1))) { $o[] = t('نطاق المرسل %1$s يشبه %2$s وليس هو.', $b, $v); break; } }
    foreach ((array)($x['replyTo'] ?? []) as $r) { $a = mb_strtolower(mi_who((array)$r)['e']); if ($a !== '' && $a !== $e && $b !== '' && mo_base($a) === '' && filter_var($a, FILTER_VALIDATE_EMAIL)) { $o[] = t('الرد يذهب إلى عنوان شخصي مختلف: %s', $a); break; } }
    return $o;
}
/** من سمح العضو بعرض صورهم دائمًا */
function mi_img_ok(): array { $l = json_decode((string)setting('mi_imgok_' . (int)(current_user()['id'] ?? 0), ''), true); return is_array($l) ? $l : []; }
function mi_img_set(string $e, bool $on): void
{
    $e = mb_strtolower(trim($e)); if (!filter_var($e, FILTER_VALIDATE_EMAIL)) throw new RuntimeException(t('طلب غير صحيح.'));
    setting_json_edit('mi_imgok_' . (int)(current_user()['id'] ?? 0), function ($l) use ($e, $on) { $l = array_values(array_diff(is_array($l) ? $l : [], [$e])); if ($on) $l[] = $e; return array_slice($l, -500); });
}

const MI_ATT = 3 * 1024 * 1024; // حد Microsoft للمرفقات داخل الطلب الواحد

/** عناوين مفصولة بفاصلة أو مسافة. عنوان غير صحيح يوقف الإرسال بدل تجاهله */
function mi_addrs(string $s): array
{
    $o = []; foreach (preg_split('/[\s,;،؛]+/u', trim($s), -1, PREG_SPLIT_NO_EMPTY) as $a) { if (!filter_var($a, FILTER_VALIDATE_EMAIL)) throw new RuntimeException(t('هذا العنوان غير صحيح: %s', mb_substr($a, 0, 80))); $o[mb_strtolower($a)] = $a; }
    return array_values($o);
}

/** تنسيق الرسالة من المحرر: وسوم وخصائص مسموحة فقط، وما عداها يُحذف ويبقى نصه */
/** $ext: 1 يسمح بالجداول، 2 يسمح أيضًا بصور داخل النص (cid فقط، لا روابط خارجية) */
function mi_html_out(string $h, int $ext = 0): string
{
    $h = trim(mb_scrub($h, 'UTF-8')); if ($h === '') return '';
    $ok = ['div', 'p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'ul', 'ol', 'li', 'a', 'blockquote', 'span', 'font', 'hr']; if ($ext) array_push($ok, 'table', 'tbody', 'tr', 'td', 'th'); if ($ext > 1) $ok[] = 'img'; $kill = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'svg', 'math', 'template', 'noscript', 'head', 'title', 'meta', 'link', 'base'];
    $d = new DOMDocument(); $was = libxml_use_internal_errors(true); $d->loadHTML('<?xml encoding="UTF-8"?><html><body><div id="r">' . $h . '</div></body></html>', LIBXML_NONET); libxml_clear_errors(); libxml_use_internal_errors($was);
    $root = $d->getElementsByTagName('body')->item(0); if (!$root) return '';
    $css = function (string $v): string { $o = []; foreach (explode(';', $v) as $x) if (preg_match('/^\s*(color|background-color|text-align|direction|font-weight|font-style|text-decoration(?:-line)?|font-size)\s*:\s*([a-z0-9#%.,() -]{1,60})\s*$/i', $x, $m) && !preg_match('/url|expression|var/i', $m[2])) $o[] = strtolower($m[1]) . ':' . $m[2]; return implode(';', $o); };
    $walk = function (DOMNode $n) use (&$walk, $ok, $kill, $css, $ext) {
        foreach (iterator_to_array($n->childNodes) as $c) {
            if ($c instanceof DOMText) continue; if (!$c instanceof DOMElement) { $n->removeChild($c); continue; }
            $t = strtolower($c->tagName); if (in_array($t, $kill, true)) { $n->removeChild($c); continue; }
            if ($ext > 1 && $t === 'div' && $c->hasAttribute('data-sigb')) { sig_walk($c, true); $dr = $c->getAttribute('dir'); foreach (iterator_to_array($c->attributes) as $a) $c->removeAttribute($a->name); if (in_array($dr, ['rtl', 'ltr', 'auto'], true)) $c->setAttribute('dir', $dr); $c->setAttribute('style', 'margin-top:16px;line-height:normal'); continue; } // التوقيع يصل كما حُفظ
            $walk($c); if (!in_array($t, $ok, true)) { while ($c->firstChild) $n->insertBefore($c->firstChild, $c); $n->removeChild($c); continue; }
            $at = []; foreach ($c->attributes as $a) $at[strtolower($a->name)] = $a->value; foreach (array_keys($at) as $k) $c->removeAttribute($k);
            $tq = $c; while ($tq && $tq->nodeName !== 'table') $tq = $tq->parentNode; $lay = $ext && $tq && ($tq->isSameNode($c) ? isset($at['data-lay']) : $tq->hasAttribute('data-lay')); // جدول تخطيط من القوالب
            if (isset($at['style']) && ($v = trim($css($at['style']) . ($lay ? ';' . mi_lay_css($at['style']) : ''), ';')) !== '') $c->setAttribute('style', $v); if (in_array($at['dir'] ?? '', ['rtl', 'ltr', 'auto'], true)) $c->setAttribute('dir', $at['dir']);
            if ($t === 'a' && isset($at['data-bt']) && preg_match('/background-color:\s*(#[0-9a-f]{6}|rgb\(\d{1,3}, ?\d{1,3}, ?\d{1,3}\))/i', $at['style'] ?? '', $bm)) { $rg = $bm[1][0] === '#' ? sscanf($bm[1], '#%02x%02x%02x') : sscanf(str_replace(' ', '', $bm[1]), 'rgb(%d,%d,%d)'); $c->setAttribute('style', 'display:inline-block;padding:11px 24px;border-radius:8px;font-weight:bold;text-decoration:none;background-color:' . sprintf('#%02x%02x%02x', ...array_map(function ($v) { return min(255, (int)$v); }, $rg)) . ';color:' . (.299 * $rg[0] + .587 * $rg[1] + .114 * $rg[2] > 150 ? '#111111' : '#ffffff')); if ($ext < 2) $c->setAttribute('data-bt', '1'); }
            if ($t === 'font' && preg_match('/^#[0-9a-f]{6}$/i', $at['color'] ?? '')) $c->setAttribute('color', $at['color']); if ($t === 'a' && preg_match('~^(https?://|mailto:)[^\s"\'<>]+$~i', $at['href'] ?? '')) $c->setAttribute('href', $at['href']);
            if ($t === 'img') { if ($ext < 2 || !preg_match('/^cid:ci-[a-z0-9]{6,20}$/', $at['src'] ?? '')) { $n->removeChild($c); continue; } $c->setAttribute('src', $at['src']); $c->setAttribute('alt', mb_substr($at['alt'] ?? '', 0, 200)); $w = max(20, min(1600, (int)($at['width'] ?? 600))); $c->setAttribute('width', (string)$w); $c->setAttribute('style', 'max-width:100%;height:auto'); }
            elseif ($t === 'table' && $lay) { $c->setAttribute('cellspacing', '0'); $c->setAttribute('cellpadding', '0'); $c->setAttribute('role', 'presentation'); if ($ext < 2) $c->setAttribute('data-lay', '1'); }
            elseif ($lay && ($t === 'td' || $t === 'th')) { }
            elseif ($t === 'table' && isset($at['data-cols'])) { $c->setAttribute('cellspacing', '0'); $c->setAttribute('style', 'width:100%;margin:8px 0'); if ($ext < 2) $c->setAttribute('data-cols', '1'); }
            elseif ($t === 'table') { $c->setAttribute('cellspacing', '0'); $c->setAttribute('style', 'border-collapse:collapse;width:100%;margin:8px 0'); } // Outlook لا يقرأ إلا التنسيق المكتوب على الخانة نفسها
            elseif ($t === 'td' && ($q = (function ($x) { while ($x && $x->nodeName !== 'table') $x = $x->parentNode; return $x; })($c)) && $q->hasAttribute('data-cols')) $c->setAttribute('style', 'width:50%;padding:0 10px;vertical-align:top');
            elseif ($t === 'td' || $t === 'th') $c->setAttribute('style', 'border:1px solid #c9d1cd;padding:6px 10px;vertical-align:top' . ($t === 'th' ? ';background-color:#f2f5f3;font-weight:bold' : '') . (($s = $c->getAttribute('style')) !== '' ? ';' . $s : ''));
        }
    };
    $walk($root); $o = ''; foreach ($root->childNodes as $c) $o .= $d->saveHTML($c); return $o;
}

/** توقيع المستخدم لكل صندوق */
function mi_sig_key(int $me, string $k): string { return 'mi_sig_' . $me . '_' . $k; }

/** اقتراح مستلمين: عملاء يحق للعضو فتحهم، وزملاؤه في الشركة */
function mi_people(int $me, int $wid, string $q): array
{
    $q = trim(mb_substr($q, 0, 60)); if ($q === '') return []; $a = addcslashes($q, '%_\\'); $l = mb_strlen($q) < 2 ? $a . '%' : '%' . $a . '%'; $o = [];
    $add = function (array $rs, callable $k) use (&$o) { foreach ($rs as $x) if (filter_var($x['e'], FILTER_VALIDATE_EMAIL)) $o += [mb_strtolower((string)$x['e']) => ['n' => (string)$x['n'], 'e' => (string)$x['e'], 'k' => $k($x), 'lg' => mi_logo((string)$x['e'])]]; };
    $st = db()->prepare("SELECT u.name n, u.email e FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.status = 'active' AND u.id <> ? AND (u.name LIKE ? OR u.email LIKE ?) LIMIT 5"); $st->execute([$wid, $me, $l, $l]); $add($st->fetchAll(), function () { return t('زميل'); });
    if (ms_crm()) { $mg = can('crm.manage'); $st = db()->prepare("SELECT name n, email e, company c FROM crm_leads WHERE workspace_id = ? AND email LIKE '%@%' AND (name LIKE ? OR email LIKE ? OR company LIKE ?)" . ($mg ? '' : ' AND (owner_id IS NULL OR owner_id = 0 OR owner_id = ?)') . ' ORDER BY (name LIKE ? OR email LIKE ?) DESC, id DESC LIMIT 8'); $st->execute(array_merge([$wid, $l, $l, $l], $mg ? [] : [$me], [$a . '%', $a . '%']));
        $add($st->fetchAll(), function ($x) { return (string)$x['c'] ?: t('عميل'); }); }
    if (ms_crm() && can('vendors.view')) try {
        $st = db()->prepare("SELECT c.name n, c.email e, v.name c FROM vendor_contacts c JOIN vendors v ON v.id = c.vendor_id AND v.workspace_id = c.workspace_id WHERE c.workspace_id = ? AND c.email LIKE '%@%' AND (c.name LIKE ? OR c.email LIKE ? OR v.name LIKE ?) ORDER BY (c.name LIKE ? OR c.email LIKE ? OR v.name LIKE ?) DESC, c.is_main DESC, c.id DESC LIMIT 8"); $st->execute([$wid, $l, $l, $l, $a . '%', $a . '%', $a . '%']); $add($st->fetchAll(), function ($x) { return (string)$x['c']; });
        $st = db()->prepare("SELECT name n, email e FROM vendors WHERE workspace_id = ? AND email LIKE '%@%' AND (name LIKE ? OR email LIKE ?) ORDER BY (name LIKE ? OR email LIKE ?) DESC, id DESC LIMIT 5"); $st->execute([$wid, $l, $l, $a . '%', $a . '%']); $add($st->fetchAll(), function () { return t('مورد'); });
    } catch (PDOException $e) { if (!in_array($e->getCode(), ['42S02', '42S22'], true)) throw $e; } // شركة لم تفتح صفحة الموردين بعد
    return array_slice(array_values($o), 0, 16);
}
/** من يراسلهم صاحب الصندوق فعلًا، الأكثر والأحدث أولًا، ومع كل واحد من يُضاف معه عادةً. يُحسب عند الطلب ولا يُحفظ */
function mi_often(int $uid, int $wid, array $box): array
{
    $r = uc_ms_root(uc_mail_get($box['id'], $box['em'])); $b = mn_batch($box, ['s' => $r . '/mailFolders/sentitems/messages?$top=200&$orderby=receivedDateTime%20desc&$select=toRecipients,ccRecipients,receivedDateTime', 'i' => $r . '/mailFolders/inbox/messages?$top=150&$orderby=receivedDateTime%20desc&$select=from,receivedDateTime']);
    $o = mi_often_calc((array)($b['s']['value'] ?? []), (array)($b['i']['value'] ?? []), array_map(function ($x) { return mb_strtolower((string)$x['em']); }, mi_all($uid, $wid)), time()); $k = mi_kinds(array_column($o, 'e'));
    foreach ($o as &$x) { $c = $k[mb_strtolower($x['e'])] ?? ''; $x['k'] = $c === 'v' ? t('مورد') : ($c === 'c' ? t('عميل') : ''); $x['lg'] = mi_logo($x['e']); } return $o;
}
function mi_often_calc(array $sent, array $in, array $mine, int $now): array
{
    $p = []; $co = []; $mine = array_flip($mine); $w = function (array $m, float $f) use ($now): float { $d = max(0, ($now - (int)strtotime((string)($m['receivedDateTime'] ?? ''))) / 86400); return $f * pow(.5, $d / 45); };
    $add = function (array $a, float $f) use (&$p, $mine): string { $x = mi_who($a); $e = mb_strtolower($x['e']); if (isset($mine[$e]) || !filter_var($e, FILTER_VALIDATE_EMAIL) || preg_match('/^(no-?reply|do-?not-?reply|mailer-daemon|postmaster|bounces?|notifications?)\b/', $e)) return ''; $p[$e] = $p[$e] ?? ['n' => $x['n'], 'e' => $x['e'], 's' => 0]; if ($p[$e]['n'] === $p[$e]['e']) $p[$e]['n'] = $x['n']; $p[$e]['s'] += $f; return $e; };
    foreach ($sent as $m) { $l = []; foreach (['toRecipients' => 3, 'ccRecipients' => 2] as $k => $f) foreach (array_slice((array)($m[$k] ?? []), 0, 20) as $a) if (($e = $add((array)$a, $w($m, $f))) !== '') $l[$e] = 1; if (count($l) > 1 && count($l) < 9) foreach ($l as $a => $_) foreach ($l as $c => $_2) if ($a !== $c) $co[$a][$c] = ($co[$a][$c] ?? 0) + 1; }
    foreach ($in as $m) $add((array)($m['from'] ?? []), $w($m, 1));
    uasort($p, function ($a, $b) { return $b['s'] <=> $a['s']; }); $p = array_slice($p, 0, 150, true); $o = [];
    foreach ($p as $e => $x) { $c = $co[$e] ?? []; arsort($c); $o[] = ['n' => $x['n'], 'e' => $x['e'], 'co' => array_slice(array_map('strval', array_keys(array_filter($c, function ($n) { return $n > 1; }))), 0, 4)]; }
    return $o;
}

/** وقت الإرسال المجدول بتوقيت الشركة، ويعود بتوقيت UTC */
function mi_when(string $v): string
{
    if ($v === '') return ''; $z = new DateTimeZone(site_timezone()); $d = DateTime::createFromFormat('!Y-m-d\TH:i', $v, $z);
    if (!$d || $d->format('Y-m-d\TH:i') !== $v || $d->getTimestamp() < time() + 120 || $d->getTimestamp() > time() + 30 * 86400) throw new RuntimeException(t('اختر وقتًا بعد دقيقتين على الأقل وخلال 30 يومًا.'));
    return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
}

/** إرسال رسالة جديدة، أو رد على $re (وللجميع إن كان $all) */
function mi_send(int $uid, string $em, array $p, array $files, array $inl = [], string $sq = ''): string // عنوان الرسالة كما خرجت، للتأكد من نسختها
{
    foreach (['re', 'body', 'html', 'subject', 'to', 'cc', 'bcc', 'rto', 'at', 'imp'] as $k) if (isset($p[$k]) && !is_string($p[$k])) throw new RuntimeException(t('طلب غير صحيح.'));
    $re = (string)($p['re'] ?? ''); $fwd = $re !== '' && !empty($p['fwd']); $when = $re === '' ? mi_when((string)($p['at'] ?? '')) : ''; if (strlen((string)($p['html'] ?? '')) > 400000) throw new RuntimeException(t('نص الرسالة طويل جدًا.'));
    $rich = mi_html_out((string)($p['html'] ?? ''), 2); $txt = $rich !== '' ? trim(html_entity_decode(strip_tags($rich), ENT_QUOTES, 'UTF-8'), " \n\r\t\u{a0}") : trim(str_replace("\r", '', (string)($p['body'] ?? ''))); $sub = trim((string)preg_replace('/\s+/u', ' ', (string)($p['subject'] ?? '')));
    $rc = function (array $l) { return array_map(function ($a) { return ['emailAddress' => ['address' => $a]]; }, $l); };
    if ($txt === '' && !$files && !$inl && !$fwd) throw new RuntimeException(t('اكتب نص الرسالة.'));
    if (mb_strlen($txt) > 50000) throw new RuntimeException(t('نص الرسالة طويل جدًا.'));
    $html = '<div dir="auto" style="font-family:Arial,Tahoma,sans-serif;font-size:14px;line-height:1.7">' . ($rich !== '' ? $rich : nl2br(e($txt), false)) . '</div>'; $box = uc_mail_get($uid, $em); $root = uc_ms_root($box); $msg = []; $path = $root . '/sendMail'; $alt = null;
    $who = function () use ($p, $rc) { // المستلمون بلا تكرار بين الخانات
        $to = mi_addrs((string)($p['to'] ?? '')); $cc = array_values(array_udiff(mi_addrs((string)($p['cc'] ?? '')), $to, 'strcasecmp')); $bc = array_values(array_udiff(mi_addrs((string)($p['bcc'] ?? '')), $to, $cc, 'strcasecmp')); $rt = mi_addrs((string)($p['rto'] ?? ''));
        if (!$to) throw new RuntimeException(t('اكتب عنوان المستلم.')); if (count($to) + count($cc) + count($bc) > 50) throw new RuntimeException(t('الحد الأقصى 50 مستلمًا في الرسالة.')); if (count($rt) > 5) throw new RuntimeException(t('اكتب 5 عناوين كحد أقصى في «الرد على».'));
        return ['toRecipients' => $rc($to), 'ccRecipients' => $rc($cc)] + ($bc ? ['bccRecipients' => $rc($bc)] : []) + ($rt ? ['replyTo' => $rc($rt)] : []);
    };
    if ($re !== '') {
        if (!preg_match('~^[A-Za-z0-9_\-=+/]{10,800}$~', $re)) throw new RuntimeException(t('لم نجد هذه الرسالة. ربما نُقلت أو حُذفت.'));
        $path = $root . '/messages/' . rawurlencode($re); $x = mi_get($uid, $em, $path . '?$select=subject,from,replyTo,toRecipients,ccRecipients,receivedDateTime,body'); $x0 = (string)($x['subject'] ?? ''); $f = mi_who((array)($x['from'] ?? [])); $b = (string)($x['body']['content'] ?? '');
        $b = strtolower((string)($x['body']['contentType'] ?? '')) === 'html' ? (string)preg_replace('#</?(html|head|body)\b[^>]*>#i', '', mi_clean($b)) : nl2br(e($b), false);
        $html .= '<br><div dir="auto" style="color:#555;font-size:13px">' . e($f['n'] . ' <' . $f['e'] . '> · ' . fmt_date((string)($x['receivedDateTime'] ?? ''), 'd/m/Y h:i A')) . '</div><blockquote style="margin:8px 0;padding-inline-start:12px;border-inline-start:2px solid #ccc">' . $b . '</blockquote>'; // Microsoft لا تضيف الرسالة الأصلية حين نرسل النص بأنفسنا
        if ($fwd) $msg = $who(); // المرفقات الأصلية تضيفها Microsoft مع إعادة التوجيه
        elseif (!empty($box['via'])) { // إن رفضت Microsoft «الرد» على Shared mailbox أرسلناه رسالةً عادية إلى المستلمين أنفسهم
            $ad = function ($l) use ($em) { $o = []; foreach ((array)$l as $a) { $e = mi_who((array)$a)['e']; if (filter_var($e, FILTER_VALIDATE_EMAIL) && strcasecmp($e, $em) !== 0) $o[mb_strtolower($e)] = $e; } return $o; };
            $t1 = $ad($x['replyTo'] ?? []) ?: $ad([$x['from'] ?? []]); $c1 = empty($p['all']) ? [] : array_diff_key($ad($x['toRecipients'] ?? []) + $ad($x['ccRecipients'] ?? []), $t1); $s0 = (string)($x['subject'] ?? '');
            if ($t1) $alt = ['subject' => preg_match('/^\s*(re|رد)\s*:/iu', $s0) ? $s0 : 'RE: ' . $s0, 'toRecipients' => $rc(array_values($t1)), 'ccRecipients' => $rc(array_values($c1))];
        }
        $path .= $fwd ? '/forward' : (empty($p['all']) ? '/reply' : '/replyAll');
    } else {
        $to = $who();
        if ($sub === '') throw new RuntimeException(t('اكتب عنوان الرسالة.'));
        $msg = ['subject' => mb_substr($sub, 0, 250)] + $to; if ($when !== '') $msg['singleValueExtendedProperties'][] = ['id' => 'SystemTime 0x3FEF', 'value' => $when]; if (preg_match('/^[a-f0-9]{32}$/', $sq)) $msg['singleValueExtendedProperties'][] = ['id' => SQ_PROP, 'value' => $sq]; // PidTagDeferredSendTime: يبقى عند Microsoft حتى موعده
    }
    if (in_array($p['imp'] ?? '', ['high', 'low'], true)) $msg['importance'] = $p['imp']; if (!empty($p['rr'])) $msg['isReadReceiptRequested'] = true; if (!empty($p['dr'])) $msg['isDeliveryReceiptRequested'] = true;
    $msg['body'] = ['contentType' => 'HTML', 'content' => $html]; $n = 0;
    foreach ($files as $f) {
        if (($n += (int)$f['size']) > MI_ATT) throw new RuntimeException(t('مجموع المرفقات أكبر من 3 ميجابايت. أزل بعضها ثم أعد الإرسال.'));
        $msg['attachments'][] = ['@odata.type' => '#microsoft.graph.fileAttachment', 'name' => $f['name'], 'contentType' => 'application/octet-stream', 'contentBytes' => base64_encode((string)file_get_contents($f['tmp']))];
    }
    $ids = []; foreach ($inl as $f) { // صور داخل النص: نتحقق من محتواها لا من اسمها، ولا نرسل صورة لا يشير إليها النص
        if (!preg_match('/^ci-[a-z0-9]{6,20}$/', $f['name']) || isset($ids[$f['name']])) throw new RuntimeException(t('طلب غير صحيح.')); $ids[$f['name']] = 1; if (strpos($rich, '"cid:' . $f['name'] . '"') === false) continue;
        $g = @getimagesize($f['tmp']); $x = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'][$g[2] ?? 0] ?? ''; if ($x === '') throw new RuntimeException(t('إحدى الصور داخل الرسالة غير صالحة. احذفها ثم أضفها من جديد.'));
        if (($n += (int)$f['size']) > MI_ATT) throw new RuntimeException(t('مجموع المرفقات أكبر من 3 ميجابايت. أزل بعضها ثم أعد الإرسال.'));
        $msg['attachments'][] = ['@odata.type' => '#microsoft.graph.fileAttachment', 'name' => $f['name'] . '.' . $x, 'contentType' => $g['mime'], 'contentId' => $f['name'], 'isInline' => true, 'contentBytes' => base64_encode((string)file_get_contents($f['tmp']))];
    }
    if (preg_match_all('/"cid:(ci-[a-z0-9]+)"/', $rich, $m) && array_diff($m[1], array_keys($ids))) throw new RuntimeException(t('إحدى الصور داخل الرسالة غير صالحة. احذفها ثم أضفها من جديد.'));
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
    return $re !== '' ? (string)($x0 ?? '') : mb_substr($sub, 0, 250);
}
