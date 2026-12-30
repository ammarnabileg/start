<?php
/** عروض الأسعار المرسلة بالبريد وحالتها، واختيار العملاء لرسالة مستقلة لكل منهم، والرد التلقائي أثناء الإجازة */
const MQ_MAX = 60; const MQ_LEADS = 60;

/* ---------- حالة العرض: من صفحة العرض نفسها، بلا أي تتبع داخل البريد ---------- */
function mq_tokens(string $h): array { return preg_match_all('/quote_view(?:\?|&amp;|&)t=([a-f0-9]{64})(?![a-f0-9])/i', $h, $m) ? array_slice(array_values(array_unique(array_map('strtolower', $m[1]))), 0, 5) : []; }
/** روابط عروض هذه الشركة داخل النص، لمن يحق له فتح صفقتها فقط */
function mq_links(string $h): array
{
    $t = mq_tokens($h); if (!$t || !ms_crm()) return []; $q = db()->prepare('SELECT q.*, UNIX_TIMESTAMP(q.expires_at) exp, UNIX_TIMESTAMP(q.last_seen_at) seen FROM quote_links q WHERE q.workspace_id = ? AND q.token_hash IN (' . implode(',', array_fill(0, count($t), '?')) . ')');
    $q->execute(array_merge([(int)ws('id')], array_map(function ($x) { return hash('sha256', $x); }, $t))); return array_values(array_filter($q->fetchAll(), function ($l) { return ql_deal((int)$l['deal_id']) !== null; }));
}
function mq_state(array $l): array
{
    $n = (int)$l['opens']; $d = function (int $t): string { return fmt_date(gmdate('Y-m-d\TH:i:s\Z', $t), 'd/m/Y h:i A'); };
    if ($l['accepted_at']) return ['ok', t('قبله العميل')]; if ($l['revoked_at']) return ['off', t('أُوقف الرابط')]; if ((int)$l['hold']) return ['wait', t('بانتظار اعتماد المدير')]; if ((int)$l['exp'] < time()) return ['off', $n ? t('انتهت صلاحيته بعد أن فُتح') : t('انتهت صلاحيته قبل أن يُفتح')];
    return $n ? ['seen', t('فُتح. عدد المرات: %1$s، وآخرها %2$s', (string)$n, $d((int)$l['seen']))] : ['sent', t('أُرسل ولم يُفتح بعد')];
}
function mq_card(array $l): array { $s = (array)json_decode((string)$l['data'], true); $x = mq_state($l); return ['t' => (string)($s['title'] ?? ''), 'no' => (string)($s['no'] ?? ''), 'k' => $x[0], 'st' => $x[1], 'u' => url('quote', ['deal' => (int)$l['deal_id']])]; }
/** بعد إرسال ناجح فقط. نحفظ رقم العرض والمستلم والوقت */
function mq_track(int $wid, int $uid, array $bx, string $html, string $who): void
{
    foreach (mq_links($html) as $l) mk_put($wid, $bx, 'quote', $uid, (int)$l['id'], sha1('q|' . $uid . '|' . mb_strtolower($who)), '', 0, $who, time());
}
function mq_view(int $wid, int $uid, array $bx): array
{
    if (!ms_crm()) throw new RuntimeException(t('عروض الأسعار غير متاحة لدورك.'));
    $q = db()->prepare("SELECT m.id mid, m.who, m.since sent, q.*, UNIX_TIMESTAMP(q.expires_at) exp, UNIX_TIMESTAMP(q.last_seen_at) seen FROM mail_marks m JOIN quote_links q ON q.id = m.slot AND q.workspace_id = m.workspace_id WHERE m.workspace_id = ? AND m.box_id = ? AND m.box = ? AND m.user_id = ? AND m.kind = 'quote' ORDER BY m.since DESC LIMIT " . MQ_MAX); $q->execute([$wid, $bx['id'], $bx['em'], $uid]); $o = [];
    foreach ($q->fetchAll() as $r) if (ql_deal((int)$r['deal_id'])) $o[] = mq_card($r) + ['w' => (string)$r['who'], 'd' => fmt_date(gmdate('Y-m-d\TH:i:s\Z', (int)$r['sent']), 'd/m/Y h:i A')]; return ['items' => $o];
}

/* ---------- عملاء لرسالة مستقلة لكل منهم ---------- */
function mm_leads(string $s, string $st): array
{
    if (!ms_crm()) throw new RuntimeException(t('العملاء غير متاحين لدورك.')); $w = "workspace_id = ? AND email LIKE '%_@_%'"; $a = [(int)ws('id')];
    if (!can('crm.manage')) { $w .= ' AND (owner_id = ? OR owner_id IS NULL OR owner_id = 0)'; $a[] = crm_uid(); } // حد صفحة العملاء نفسه
    if ($st !== '' && isset(crm_stages()[$st])) { $w .= ' AND stage = ?'; $a[] = $st; } if (($s = trim($s)) !== '') { $w .= ' AND (' . ar_like('name') . ' OR ' . ar_like('company') . ' OR email LIKE ?)'; array_push($a, ar_like_q($s), ar_like_q($s), like_q($s)); }
    $q = db()->prepare("SELECT name, company, email, unsub FROM crm_leads WHERE $w ORDER BY updated_at DESC, id DESC LIMIT 400"); $q->execute($a); $o = []; $no = 0;
    foreach ($q->fetchAll() as $r) { $e = mb_strtolower(trim((string)$r['email'])); if (!filter_var($e, FILTER_VALIDATE_EMAIL) || isset($o[$e])) continue; if ((int)$r['unsub']) { $no++; continue; } $o[$e] = ['e' => $e, 'n' => trim((string)$r['name']), 'c' => trim((string)$r['company'])]; }
    return ['items' => array_slice(array_values($o), 0, MQ_LEADS), 'more' => count($o) > MQ_LEADS, 'un' => $no];
}

/* ---------- رد الإجازة: تحفظه Microsoft وترسله هي، ولا ترسل المنصة شيئًا ---------- */
function va_own(array $bx): void { if ($bx['sh']) throw new RuntimeException(t('رد الإجازة متاح لبريدك الشخصي فقط.')); }
function va_hash(array $s): string { return sha1((string)json_encode([$s['status'] ?? '', $s['externalAudience'] ?? '', $s['scheduledStartDateTime'] ?? '', $s['scheduledEndDateTime'] ?? '', $s['internalReplyMessage'] ?? '', $s['externalReplyMessage'] ?? ''])); }
function va_read(int $uid, array $bx): array { return mg_api(mg_access($uid, 'set', $bx['em']), 'set', 'GET', '/me/mailboxSettings/automaticRepliesSetting'); }
function va_get(int $uid, array $bx): array
{
    va_own($bx); if (!mg_get($uid, 'set', $bx['em'])) return ['need' => 1]; $s = va_read($uid, $bx); $z = new DateTimeZone(site_timezone()); $on = strtolower((string)($s['status'] ?? 'disabled'));
    $d = function (string $k) use ($s, $z): string { try { return (new DateTime(substr((string)($s[$k]['dateTime'] ?? ''), 0, 19) ?: 'x', new DateTimeZone((string)($s[$k]['timeZone'] ?? 'UTC') ?: 'UTC')))->setTimezone($z)->format('Y-m-d\TH:i'); } catch (Throwable $e) { return ''; } };
    $tx = function (string $k) use ($s): string { return trim((string)preg_replace("/\n{3,}/", "\n\n", vi_html_text((string)($s[$k] ?? '')))); }; $sch = $on === 'scheduled'; $end = $sch ? $d('scheduledEndDateTime') : '';
    return ['on' => $on === 'alwaysenabled' || ($sch && $end > (new DateTime('now', $z))->format('Y-m-d\TH:i')), 'open' => $on === 'alwaysenabled', 'a' => $sch ? $d('scheduledStartDateTime') : '', 'b' => $end, 'in' => $tx('internalReplyMessage'), 'ex' => $tx('externalReplyMessage'), 'who' => ['none' => 'none', 'contactsonly' => 'contactsOnly'][strtolower((string)($s['externalAudience'] ?? ''))] ?? 'all', 'h' => va_hash($s)];
}
function va_save(int $uid, array $bx, array $p): array
{
    va_own($bx); $g = function (string $k, int $n) use ($p): string { return is_string($p[$k] ?? null) ? mb_substr(trim(str_replace("\r", '', mb_scrub($p[$k], 'UTF-8'))), 0, $n) : ''; };
    if ($g('on', 1) !== '1') $b = ['status' => 'disabled'];
    else {
        $z = new DateTimeZone(site_timezone()); $dt = function (string $v) use ($z): ?DateTime { $d = DateTime::createFromFormat('!Y-m-d\TH:i', $v, $z); return $d && $d->format('Y-m-d\TH:i') === $v ? $d : null; }; $x = $dt($g('a', 16)); $y = $dt($g('b', 16)); $now = time();
        if (!$x || !$y) throw new RuntimeException(t('حدد بداية الإجازة ونهايتها.')); if ($y->getTimestamp() <= $now || $y <= $x) throw new RuntimeException(t('يجب أن تكون نهاية الإجازة بعد بدايتها وبعد الآن.')); if ($y->getTimestamp() > $now + 180 * 86400) throw new RuntimeException(t('الحد الأقصى لنهاية الإجازة 180 يومًا من الآن.'));
        $in = $g('in', 5000); $who = in_array($g('who', 12), ['none', 'contactsOnly'], true) ? $g('who', 12) : 'all'; $ex = $g('ex', 5000); if ($ex === '') $ex = $in; if ($in === '') throw new RuntimeException(t('اكتب نص الرد.'));
        $u = new DateTimeZone('UTC'); $f = function (DateTime $d) use ($u): array { return ['dateTime' => (clone $d)->setTimezone($u)->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC']; }; $h = function (string $s): string { return '<div dir="auto">' . nl2br(e($s), false) . '</div>'; };
        $b = ['status' => 'scheduled', 'externalAudience' => $who, 'scheduledStartDateTime' => $f($x), 'scheduledEndDateTime' => $f($y), 'internalReplyMessage' => $h($in), 'externalReplyMessage' => $h($ex)];
    }
    if (!hash_equals(va_hash(va_read($uid, $bx)), $g('h', 40))) throw new RuntimeException(t('تغيّر رد الإجازة من مكان آخر بعد أن فتحت النافذة. أغلقها ثم افتحها لترى الموجود.'));
    mg_api(mg_access($uid, 'set', $bx['em']), 'set', 'PATCH', '/me/mailboxSettings', ['automaticRepliesSetting' => $b]); log_activity('mail.vacation', $bx['em'] . ' · ' . ($b['status'] === 'disabled' ? t('إيقاف') : t('تشغيل'))); return va_get($uid, $bx);
}
