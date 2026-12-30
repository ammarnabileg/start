<?php
/** مرفقات البريد ودعوات الاجتماعات: مكتبة المرفقات والبحث بأسمائها، وتنزيل مرفقات الرسالة في ملف واحد، والرد على الدعوة. لا يُحفظ أي مرفق في المنصة */
const MFL_T = ['pdf' => '/\.pdf$/i', 'doc' => '/\.(docx?|rtf|txt|odt|pptx?)$/i', 'xls' => '/\.(xlsx?|xlsm|csv|ods)$/i', 'img' => '/\.(png|jpe?g|gif|webp|bmp|heic|tiff?)$/i', 'oth' => ''];
const MFL_ZN = 30; const MFL_ZB = 41943040;

/** مرفق حقيقي، لا شعار أو صورة توقيع داخل النص */
function mfl_real(array $f): bool { return empty($f['isInline']) || !preg_match('/\.(png|jpe?g|gif|webp|bmp)$|^[^.]*$/i', (string)($f['name'] ?? '')); }
function mfl_type(string $n): string { foreach (MFL_T as $k => $rx) if ($rx !== '' && preg_match($rx, $n)) return $k; return 'oth'; }
/** كلمات البحث بلا رموز تغيّر معنى الاستعلام */
function mfl_words(string $q): array { $q = trim((string)preg_replace('/[^\p{L}\p{N}]+|\b(AND|OR|NOT|NEAR)\b/u', ' ', $q)); return $q === '' ? [] : array_slice(preg_split('/\s+/u', $q) ?: [], 0, 6); }

/** أحدث المرفقات. Microsoft تبحث في أسماء الملفات فقط، لا داخلها */
function mfl_list(array $bx, string $q, string $ty, string $skip): array
{
    $w = mfl_words($q); if (trim($q) !== '' && mb_strlen(implode('', $w)) < 2) throw new RuntimeException(t('اكتب حرفين على الأقل للبحث.')); $ty = isset(MFL_T[$ty]) ? $ty : '';
    $root = uc_ms_root(uc_mail_get($bx['id'], $bx['em'])); $sel = '$top=25&$select=id,subject,from,receivedDateTime'; $o = []; $t0 = microtime(true); $nx = $skip;
    for ($i = 0; $i < 4; $i++) {
        if ($w) $path = $root . '/messages?' . $sel . '&$search=' . rawurlencode('"' . implode(' ', array_map(function ($x) { return 'attachment:' . $x; }, $w)) . '"') . (strlen($nx) > 1 && strlen($nx) < 3000 && $nx[0] === 't' ? '&$skiptoken=' . rawurlencode(substr($nx, 1)) : '');
        else $path = $root . '/messages?' . $sel . '&$skip=' . max(0, min(5000, (int)$nx)) . '&$orderby=receivedDateTime%20desc&$filter=' . rawurlencode('receivedDateTime ge 1970-01-01T00:00:00Z and hasAttachments eq true');
        $j = mi_get($bx['id'], $bx['em'], $path); $l = (array)($j['value'] ?? []); $rq = []; foreach ($l as $n => $x) $rq['a' . $n] = $root . '/messages/' . rawurlencode((string)$x['id']) . '/attachments?$select=id,name,size,isInline&$top=30';
        $at = $rq ? mn_batch($bx, $rq) : [];
        foreach ($l as $n => $x) {
            $f = []; foreach ((array)($at['a' . $n]['value'] ?? []) as $a) {
                $nm = (string)($a['name'] ?? ''); if (!mfl_real($a) || ($ty !== '' && mfl_type($nm) !== $ty)) continue; $low = mb_strtolower($nm); foreach ($w as $z) if (mb_strpos($low, mb_strtolower($z)) === false) continue 2;
                $f[] = ['i' => (string)($a['id'] ?? ''), 'n' => $nm, 'v' => (int)(mi_att_type($nm) !== ''), 'k' => max(1, (int)round((int)($a['size'] ?? 0) / 1024))];
            }
            if ($f) { $fr = mi_who((array)($x['from'] ?? [])); $d = (string)($x['receivedDateTime'] ?? ''); $o[] = ['id' => (string)$x['id'], 's' => (string)($x['subject'] ?? ''), 'f' => $fr['n'], 'd' => fmt_date($d, 'd/m/Y'), 'ts' => (int)strtotime($d), 'at' => $f]; }
        }
        $u = (string)($j['@odata.nextLink'] ?? ''); if ($u === '') { $nx = ''; break; }
        if ($w) { if (!preg_match('/[?&](?:\$|%24)skiptoken=([^&]+)/i', $u, $m)) { $nx = ''; break; } $nx = 't' . rawurldecode($m[1]); } else $nx = (string)((int)$nx + 25);
        if (array_sum(array_map(function ($x) { return count($x['at']); }, $o)) >= 25 || microtime(true) - $t0 > 12) break;
    }
    return ['items' => $o, 'next' => $nx];
}

/** اسم آمن وغير مكرر داخل الملف المضغوط */
function mfl_name(string $n, array &$used): string
{
    $n = trim((string)preg_replace('/[\x00-\x1f\x7f\/\\\\:*?"<>|]+/u', ' ', mb_scrub($n, 'UTF-8')), " ."); if ($n === '') $n = 'file'; $n = mb_strlen($n) > 120 ? mb_substr($n, 0, 100) . mb_substr($n, -20) : $n;
    $x = pathinfo($n, PATHINFO_EXTENSION); $b = $x !== '' ? mb_substr($n, 0, mb_strlen($n) - mb_strlen($x) - 1) : $n; $c = $n; for ($i = 2; isset($used[mb_strtolower($c)]); $i++) $c = $b . ' (' . $i . ')' . ($x !== '' ? '.' . $x : ''); $used[mb_strtolower($c)] = 1; return $c;
}
/** كل مرفقات الرسالة في ملف واحد. ما لا يُنزَّل يُذكر داخل الملف */
function mfl_zip(int $me, array $bx, string $id): void
{
    if (!preg_match(MI_IDRX, $id)) throw new RuntimeException(t('لم نجد هذه الرسالة. ربما نُقلت أو حُذفت.')); if (!ai_lock('mflzip', $me)) throw new RuntimeException(t('يوجد تنزيل آخر قيد التجهيز. انتظر حتى ينتهي.')); $tmp = '';
    try {
        $p = uc_ms_root(uc_mail_get($bx['id'], $bx['em'])) . '/messages/' . rawurlencode($id); $l = array_values(array_filter((array)(mi_get($bx['id'], $bx['em'], $p . '/attachments?$select=id,name,size,isInline&$top=100')['value'] ?? []), 'mfl_real'));
        if (!$l) throw new RuntimeException(t('لا مرفقات في هذه الرسالة.')); if (count($l) > MFL_ZN || array_sum(array_column($l, 'size')) > MFL_ZB) throw new RuntimeException(t('المرفقات أكثر من 30 ملفًا أو أكبر من 40 ميجابايت. نزّلها واحدًا واحدًا.'));
        @ini_set('memory_limit', '256M'); $tmp = (string)tempnam(sys_get_temp_dir(), 'mfl'); $z = new ZipArchive(); if ($z->open($tmp, ZipArchive::OVERWRITE) !== true) throw new RuntimeException(t('تعذّر تجهيز الملف. حاول مرة أخرى.')); $u = []; $no = []; $n = 0;
        foreach ($l as $a) { $x = mi_get($bx['id'], $bx['em'], $p . '/attachments/' . rawurlencode((string)$a['id'])); if (!isset($x['contentBytes'])) { $no[] = (string)($a['name'] ?? ''); continue; } $z->addFromString(mfl_name((string)($a['name'] ?? ''), $u), (string)base64_decode((string)$x['contentBytes'])); $n++; unset($x); }
        if (!$n) { $z->addFromString('x', ''); $z->close(); throw new RuntimeException(t('هذا المرفق رسالة أو رابط. افتحه في Outlook.')); }
        if ($no) $z->addFromString(mfl_name(t('ملفات لم تُنزَّل') . '.txt', $u), "\xEF\xBB\xBF" . t('هذه المرفقات رسائل أو روابط. افتحها في Outlook:') . "\r\n" . implode("\r\n", $no)); $z->close();
        clearstatcache(); header('Content-Type: application/zip'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store, private'); header('X-Left-Out: ' . count($no)); header('Content-Length: ' . filesize($tmp)); header('Content-Disposition: attachment; filename="attachments.zip"'); readfile($tmp);
    } finally { if ($tmp !== '') @unlink($tmp); ai_unlock('mflzip', $me); }
}

/** الموعد المرتبط برسالة الدعوة كما تعيده Microsoft مع الرسالة نفسها، فلا نخمّنه من العنوان أو الوقت */
function mfl_event(array $bx, string $id): array
{
    if (!preg_match(MI_IDRX, $id)) throw new RuntimeException(t('لم نجد هذه الرسالة. ربما نُقلت أو حُذفت.'));
    $x = mi_get($bx['id'], $bx['em'], uc_ms_root(uc_mail_get($bx['id'], $bx['em'])) . '/messages/' . rawurlencode($id) . '?$expand=microsoft.graph.eventMessage/event'); return [(string)($x['meetingMessageType'] ?? ''), (array)($x['event'] ?? [])];
}
/** '' = يمكن الرد من هنا، on = يلزم تفعيل إدارة المواعيد، no = افتحها في Outlook */
function mfl_can(int $me, array $bx): string
{
    if ($bx['sh'] || $bx['id'] !== $me) return 'no'; $c = tm_get($me); if (!$c || strcasecmp((string)$c['email'], $bx['em']) !== 0) return 'no'; return mg_get($me, 'cal', $bx['em']) ? '' : 'on';
}
function mfl_ended(array $v): bool { return empty($v['recurrence']) && ($v['type'] ?? '') !== 'seriesMaster' && (int)strtotime(substr((string)($v['end']['dateTime'] ?? ''), 0, 19) . 'Z') < time(); }
function mfl_inv(int $me, array $bx, string $id): array
{
    [$k, $v] = mfl_event($bx, $id); if (!$v) return ['no' => 1, 'x' => (int)($k === 'meetingCancelled')]; $al = !empty($v['isAllDay']); $s = substr((string)($v['start']['dateTime'] ?? ''), 0, 19); $e = substr((string)($v['end']['dateTime'] ?? ''), 0, 19); if ($s === '') return ['no' => 1, 'x' => 0];
    if ($al) { $a = date('d/m/Y', strtotime($s)); $b = date('d/m/Y', strtotime($e) - 86400); $w = $a === $b ? $a : $a . ' - ' . $b; } else { $a = fmt_date($s . 'Z', 'd/m/Y'); $b = fmt_date($e . 'Z', 'd/m/Y'); $w = fmt_date($s . 'Z', 'd/m/Y h:i A') . ' - ' . fmt_date($e . 'Z', $a === $b ? 'h:i A' : 'd/m/Y h:i A'); }
    $x = $k === 'meetingCancelled' || !empty($v['isCancelled']); $end = mfl_ended($v); $j = (string)($v['onlineMeeting']['joinUrl'] ?? ''); $r = (string)($v['responseStatus']['response'] ?? '');
    return ['s' => (string)($v['subject'] ?? ''), 'w' => $w, 'al' => $al, 'p' => (string)($v['location']['displayName'] ?? ''), 'o' => mi_who((array)($v['organizer'] ?? []))['n'], 'g' => count((array)($v['attendees'] ?? [])), 'r' => ['accepted' => 'a', 'tentativelyAccepted' => 't', 'declined' => 'd'][$r] ?? '', 'rec' => (int)!mfl_once($v), 'x' => (int)$x, 'end' => (int)$end, 'own' => (int)!empty($v['isOrganizer']),
        'j' => !$x && !$end && preg_match('~^https://(teams\.microsoft\.com|teams\.live\.com)/~', $j) ? $j : '', 'can' => $x || $end || !empty($v['isOrganizer']) ? 'none' : mfl_can($me, $bx)];
}
function mfl_once(array $v): bool { return empty($v['recurrence']) && !in_array($v['type'] ?? '', ['seriesMaster', 'occurrence', 'exception'], true); }
/** الرد على الدعوة. يصل الرد إلى المنظم، فلا يُرسل إلا بضغطة واضحة ومرة واحدة */
function mfl_rsvp(int $me, array $bx, string $id, string $a, string $note): array
{
    $op = ['a' => 'accept', 't' => 'tentativelyAccept', 'd' => 'decline'][$a] ?? ''; if ($op === '') throw new RuntimeException(t('طلب غير صحيح.')); $c = mfl_can($me, $bx);
    if ($c !== '') throw new RuntimeException($c === 'on' ? t('فعّل إدارة المواعيد أولًا.') : t('يمكن الرد من هنا على دعوات بريدك الشخصي المربوط في Teams فقط.')); if (!ai_lock('mflrsvp', $me)) throw new RuntimeException(t('يوجد رد قيد الإرسال. انتظر حتى ينتهي.'));
    try {
        [$k, $v] = mfl_event($bx, $id); if (!$v || empty($v['id'])) throw new RuntimeException(t('لم نجد هذا الموعد. ربما أُلغي أو حُذف.')); if ($k === 'meetingCancelled' || !empty($v['isCancelled'])) throw new RuntimeException(t('أُلغي هذا الموعد من قبل.')); if (!empty($v['isOrganizer'])) throw new RuntimeException(t('أنت منظم هذا الاجتماع.')); if (mfl_ended($v)) throw new RuntimeException(t('انتهى وقت هذا الاجتماع.'));
        if (($v['responseStatus']['response'] ?? '') === ['a' => 'accepted', 't' => 'tentativelyAccepted', 'd' => 'declined'][$a]) return ['r' => $a, 'same' => 1]; // أُرسل من قبل: لا نرسله ثانية
        $n = mb_substr(trim($note), 0, 1000); mg_api(mg_access($me, 'cal', $bx['em']), 'cal', 'POST', '/me/events/' . rawurlencode((string)$v['id']) . '/' . $op, ['sendResponse' => true] + ($n !== '' ? ['comment' => $n] : [])); log_activity('calendar.rsvp', 'Outlook'); return ['r' => $a];
    } finally { ai_unlock('mflrsvp', $me); }
}
