<?php
/** عرض السعر التفاعلي: نسخة من مستند الصفقة برابط سري، يختار العميل بنودها ويوافق، ويرى العضو متى فُتحت. النسخة لا تضم إلا ما يجوز أن يراه العميل */

const QL_SECS = ['intro', 'items', 'steps', 'faq', 'sum'];
const QL_NOW = 30; // ثانية: من آخر نبضة ليُعد العميل مشاهدًا الآن

function ql_dp(string $cur): int { return preg_match('/^(KWD|BHD|OMR|JOD|TND|LYD|IQD|د\.?ك|د\.?ب|ر\.?ع)/iu', trim($cur)) ? 3 : 2; }
function ql_money(float $v, string $cur): string { $d = ql_dp($cur); return trim(number_format($v, abs($v - round($v)) < 0.0005 ? 0 : $d) . ' ' . $cur); }
function ql_dur(int $s): string { return $s >= 60 ? t('%s د %s ث', (string)intdiv($s, 60), (string)($s % 60)) : t('%s ث', (string)$s); }
function ql_txt($v, int $m): string { return mb_substr(trim((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', is_scalar($v) ? mb_scrub((string)$v, 'UTF-8') : '')), 0, $m); }

/** الصفقة إن كان للعضو حق فتح مستندها */
function ql_deal(int $id): ?array
{
    $st = db()->prepare('SELECT d.*, l.name lname, l.company lcompany, l.email lemail, l.phone lphone, l.owner_id lowner FROM crm_deals d JOIN crm_leads l ON l.id = d.lead_id AND l.workspace_id = d.workspace_id WHERE d.id = ? AND d.workspace_id = ?');
    $st->execute([$id, (int)ws('id')]); $d = $st->fetch();
    return $d && (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? crm_can_edit(['owner_id' => (int)$d['lowner']]) : crm_can_see(['owner_id' => (int)$d['lowner']])) ? $d : null;
}

/** بنود المستند المحفوظ وضريبته وعملته. اسم الصفقة داخلي، فلا يُملأ به ما يراه العميل */
function ql_doc(array $d): array
{
    $w = (int)ws('id'); $S = json_decode((string)setting('crm_doc_' . (int)$d['id'], ''), true); $x = is_array($S) ? (array)($S['t']['q'] ?? []) : [];
    if (is_array($S) && !empty($S['rows'])) { $rows = array_map(function ($r) { return [(string)$r[0], (float)$r[1], (float)$r[2]]; }, $S['rows']); $tax = (float)$S['tax']; $cur = (string)$S['cur']; $disc = $S['disc'] ?? null; }
    else {
        $it = array_values(array_filter(json_decode((string)setting('crm_deal_items_' . (int)$d['id'], ''), true) ?: [], 'is_array')) ?: [['t' => '', 'q' => 1, 'p' => (float)$d['value']]];
        $rows = array_map(function ($r) { return [(string)($r['t'] ?? ''), (float)($r['q'] ?? 1), (float)($r['p'] ?? 0)]; }, $it); $tax = min(100.0, max(0.0, (float)setting('crm_tax_' . $w, '0'))); $cur = (string)setting('crm_currency_' . $w, '');
    }
    $no = 'Q-' . fmt_date((string)$d['created_at'], 'Y') . '-' . str_pad((string)$d['id'], 4, '0', STR_PAD_LEFT); $mt = crm_mail_tpl();
    return ['rows' => $rows, 'tax' => $tax, 'cur' => $cur, 'no' => (string)($x['no'] ?? '') ?: $no, 'about' => trim((string)($x['about'] ?? '')) === trim((string)$d['title']) ? '' : (string)($x['about'] ?? ''), 'from' => (string)($x['from'] ?? $mt['footer'] ?? ''), 'valid' => (string)($x['valid'] ?? ''),
        'col' => preg_match('/^#[0-9a-f]{6}$/i', (string)$mt['color']) ? (string)$mt['color'] : '#078248', 'logo' => preg_match('~^https://[^\s"\'<>]+$~i', (string)$mt['logo']) ? (string)$mt['logo'] : '', 'disc' => $disc ?? null, 'h' => sha1(json_encode(array_merge([$rows, $tax, $cur], empty($disc) ? [] : [$disc])))];
}

/** آخر رابط غير ملغى للصفقة */
function ql_get(int $deal): ?array
{
    $st = db()->prepare('SELECT q.*, UNIX_TIMESTAMP(q.expires_at) exp, UNIX_TIMESTAMP(q.last_seen_at) seen, UNIX_TIMESTAMP() now FROM quote_links q WHERE q.deal_id = ? AND q.workspace_id = ? AND q.revoked_at IS NULL ORDER BY q.id DESC LIMIT 1');
    $st->execute([$deal, (int)ws('id')]); return $st->fetch() ?: null;
}

function ql_url(array $l): string { $t = decrypt_secret((string)$l['token_enc']); return $t === '' ? '' : clean_url(rtrim(base_url(), '/') . '/' . url('quote_view', ['t' => $t])); }

/** الخصم قبل الضريبة: ['p', نسبة] أو ['a', مبلغ لا يزيد على المجموع] */
function ql_disc($d, float $sub, int $dp): float { if (!is_array($d) || (float)($d[1] ?? 0) <= 0 || $sub <= 0) return 0.0; return $d[0] === 'p' ? round($sub * min(100.0, (float)$d[1]) / 100, $dp) : min($sub, round((float)$d[1], $dp)); }

/** الإجماليات من النسخة المحفوظة واختيار العميل. المتصفح يرسل الاختيار فقط ولا يرسل أسعارًا */
function ql_calc(array $s, ?array $pick = null): array
{
    $dp = ql_dp((string)$s['cur']); $sub = 0.0; $on = []; $q = []; $pon = is_array($pick) ? array_map('intval', array_filter((array)($pick['on'] ?? []), 'is_numeric')) : null;
    foreach ($s['items'] as $i => $x) {
        $k = $x['m'] === 'req' || ($pon === null ? $x['m'] === 'on' : in_array($i, $pon, true)); $n = (float)$x['q'];
        if (!empty($x['max']) && isset($pick['q'][$i]) && is_numeric($pick['q'][$i])) $n = round(min((float)$x['max'], max(min(1.0, (float)$x['q']), (float)$pick['q'][$i])), 3);
        $q[$i] = $n; if ($k) { $on[] = $i; $sub = round($sub + round($n * (float)$x['p'], $dp), $dp); }
    }
    $dc = ql_disc($s['disc'] ?? null, $sub, $dp); $net = round($sub - $dc, $dp); $tv = round($net * (float)$s['tax'] / 100, $dp);
    return ['on' => $on, 'q' => $q, 'sub' => $sub, 'disc' => $dc, 'tax' => $tv, 'total' => round($net + $tv, $dp)];
}

/* ---------- اعتماد العروض الكبيرة ---------- */
function ql_boss(): bool { return can('crm.manage') || is_ws_owner(); }
function ql_limit(): float { return max(0.0, (float)setting('ql_limit_' . (int)ws('id'), '0')); }
/** أعلى إجمالي قد يصل إليه العميل: كل البنود بأقصى كمياتها. وإلا تجاوز الحد باختياره بعد الاعتماد */
function ql_top(array $s): float
{
    $q = []; $on = []; foreach ($s['items'] as $i => $x) { $neg = (float)$x['p'] < 0; $q[$i] = $neg ? 0 : max((float)$x['q'], (float)$x['max']); if (!$neg) $on[] = $i; } // الخصم الاختياري قد يلغيه العميل، فلا يُحسب
    return (float)ql_calc($s, ['on' => $on, 'q' => $q])['total'];
}
/** اعتماد العرض أو إعادته. رقم النسخة يمنع اعتماد نسخة لم يرها المدير */
function ql_decide(array $d, bool $ok, int $rev, string $why): void
{
    if (!ql_boss()) throw new RuntimeException(t('اعتماد العروض لمن يدير العملاء في شركتك.')); $l = ql_get((int)$d['id']); $w = (int)ws('id'); $by = (string)(current_user()['name'] ?? '');
    if (!$l || !(int)$l['hold']) throw new RuntimeException(t('تغيّرت حالة العرض الآن. حدّث الصفحة.')); $s = json_decode((string)$l['data'], true); $to = (int)$l['hold']; $why = ql_txt($why, 300);
    if ($ok) { $u = db()->prepare('UPDATE quote_links SET hold = 0 WHERE id = ? AND workspace_id = ? AND rev = ? AND hold > 0 AND revoked_at IS NULL'); $u->execute([(int)$l['id'], $w, $rev]); if (!$u->rowCount()) throw new RuntimeException(t('تغيّرت حالة العرض الآن. حدّث الصفحة.')); }
    elseif ((int)$l['rev'] !== $rev) throw new RuntimeException(t('تغيّرت حالة العرض الآن. حدّث الصفحة.'));
    elseif (mb_strlen($why) < 3) throw new RuntimeException(t('اكتب ما يجب تعديله.'));
    ql_event((int)$l['id'], $ok ? 'pass' : 'back', $ok ? $by : $by . "\n" . $why); log_activity($ok ? 'crm.quote_pass' : 'crm.quote_back', (string)$s['no']);
    if ($to !== crm_uid()) crm_notify($to, (int)$d['lead_id'], 'quote', $ok ? ['اعتمد %s عرض السعر %s. أرسل الرابط إلى العميل.', $by, (string)$s['no'], '#' . (int)$d['id']] : ['أعاد %s عرض السعر %s للتعديل: %s', $by, (string)$s['no'], $why, '#' . (int)$d['id']]);
}

/** ينشئ الرابط أو يحدّث نسخته. الرابط نفسه يبقى بعد التحديث، والعرض الموافَق عليه لا يتغير */
function ql_save(array $d, array $p): array
{
    $doc = ql_doc($d); $l = ql_get((int)$d['id']); $me = current_user();
    if ($l && $l['accepted_at']) throw new RuntimeException(t('وافق العميل على هذا العرض، فلا يمكن تعديله. أوقف الرابط ثم أنشئ عرضًا جديدًا.'));
    if (!hash_equals($doc['h'], (string)($p['h'] ?? ''))) throw new RuntimeException(t('تغيّرت بنود المستند بعد فتح هذه الصفحة. حدّث الصفحة وراجعها.'));
    if (isset($p['rev']) && (int)ql_txt($p['rev'], 9) !== ($l ? (int)$l['rev'] : 0)) throw new RuntimeException(t('عدّل عضو آخر هذا العرض بعد أن فتحته. افتح الصفحة من جديد لترى تعديله، ثم أضف تعديلك.'));
    if (trim($doc['cur']) === '') throw new RuntimeException(t('حدد عملة العرض في مستند الصفقة أولًا.'));
    if (count($doc['rows']) > 100) throw new RuntimeException(t('الرابط التفاعلي يعرض 100 بند كحد أقصى.'));
    $ttl = ql_txt($p['title'] ?? '', 160); if ($ttl === '') throw new RuntimeException(t('اكتب عنوان العرض.'));
    $it = []; $m = (array)($p['m'] ?? []); $ds = (array)($p['d'] ?? []); $mx = (array)($p['max'] ?? []);
    foreach ($doc['rows'] as $i => $r) {
        $n = ql_txt($r[0], 1000); if ($n === '') throw new RuntimeException(t('في المستند بند بلا وصف. اكتب وصفه أولًا.')); $mode = in_array($m[$i] ?? '', ['req', 'on', 'off'], true) ? $m[$i] : 'req'; $x = trim(ql_txt($mx[$i] ?? '', 12)); $max = 0.0;
        if ($x !== '') { $v = crm_num($x); if ($v === false || (float)$v < $r[1] || (float)$v > 1000000) throw new RuntimeException(t('أقصى كمية للبند «%s» يجب ألا تقل عن كميته في العرض.', mb_substr($n, 0, 60))); $max = (float)$v; }
        $it[] = ['t' => $n, 'd' => ql_txt($ds[$i] ?? '', 300), 'q' => $r[1], 'p' => $r[2], 'm' => $mode, 'max' => $max];
    }
    $pair = function (string $a, string $b, int $lim) use ($p) { $o = []; $B = (array)($p[$b] ?? []); foreach (array_values((array)($p[$a] ?? [])) as $i => $v) { $x = ql_txt($v, 160); $y = ql_txt(array_values($B)[$i] ?? '', 800); if ($x === '' && $y === '') continue; if ($x === '') throw new RuntimeException(t('اكتب عنوانًا لكل مرحلة ونصًا لكل سؤال.')); $o[] = [$x, $y]; } return array_slice($o, 0, $lim); };
    $z = new DateTimeZone(site_timezone()); $e = DateTime::createFromFormat('!Y-m-d', ql_txt($p['until'] ?? '', 10), $z); $td = new DateTime('today', $z);
    if (!$e || $e->format('Y-m-d') !== ($p['until'] ?? '') || $e < $td || $e > (clone $td)->modify('+1 year')) throw new RuntimeException(t('اختر تاريخ صلاحية من اليوم وحتى سنة.')); $e->setTime(23, 59, 59);
    $s = ['title' => $ttl, 'intro' => ql_txt($p['intro'] ?? '', 1500), 'items' => $it, 'steps' => $pair('st', 'sd', 6), 'faq' => $pair('fq', 'fa', 8), 'tax' => $doc['tax'], 'disc' => $doc['disc'], 'cur' => $doc['cur'], 'no' => ql_txt($doc['no'], 60), 'from' => ql_txt($doc['from'], 1000),
        'co' => (string)ws('name'), 'by' => (string)($me['name'] ?? ''), 'col' => $doc['col'], 'logo' => $doc['logo'], 'tz' => site_timezone(), 'lang' => ($p['lang'] ?? '') === 'en' ? 'en' : 'ar', 'date' => time()];
    $js = json_encode($s, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); $w = (int)ws('id'); $lim = ql_limit(); $hold = $lim > 0 && !ql_boss() && ql_top($s) >= $lim ? (int)$me['id'] : 0;
    if ($l) {
        $o = (array)json_decode((string)$l['data'], true); $kq = array_flip(['items', 'tax', 'disc', 'cur']); $same = json_encode(array_intersect_key($o, $kq)) === json_encode(array_intersect_key((array)json_decode($js, true), $kq)); // لم تتغير البنود: يبقى اختيار العميل
        $u = db()->prepare('UPDATE quote_links SET data = ?, rev = rev + 1, hold = ?, pick = IF(' . (int)$same . ', pick, NULL), last_total = IF(' . (int)$same . ', last_total, NULL), expires_at = FROM_UNIXTIME(?) WHERE id = ? AND workspace_id = ? AND rev = ? AND accepted_at IS NULL AND revoked_at IS NULL'); $u->execute([$js, $hold, $e->getTimestamp(), $l['id'], $w, (int)$l['rev']]);
        if (!$u->rowCount()) throw new RuntimeException(t('تغيّرت حالة العرض الآن. حدّث الصفحة.')); ql_event((int)$l['id'], 'updated'); log_activity('crm.quote_update', $s['no']);
    } else {
        $k = db()->prepare('SELECT GET_LOCK(?, 5)'); $k->execute(['qlink_' . $w . '_' . (int)$d['id']]); $k->fetchColumn(); if (ql_get((int)$d['id'])) throw new RuntimeException(t('تغيّرت حالة العرض الآن. حدّث الصفحة.')); // ضغطتان معًا: رابط واحد
        $tok = bin2hex(random_bytes(32));
        db()->prepare('INSERT INTO quote_links (workspace_id, deal_id, token_hash, token_enc, data, expires_at, created_by, hold) VALUES (?, ?, ?, ?, ?, FROM_UNIXTIME(?), ?, ?)')->execute([$w, (int)$d['id'], hash('sha256', $tok), encrypt_secret($tok), $js, $e->getTimestamp(), (int)$me['id'], $hold]);
        ql_event((int)db()->lastInsertId(), 'created'); log_activity('crm.quote_link', $s['no']); crm_act_add((int)$d['lead_id'], 'note', note('أُنشئ رابط عرض السعر: %s', $s['no']));
    }
    $l = ql_get((int)$d['id']); if ($hold && $l) { ql_event((int)$l['id'], 'hold', (string)$me['name']); foreach (ws_can_users('crm.manage') as $bu) crm_notify((int)$bu, (int)$d['lead_id'], 'quote', ['ينتظر اعتمادك عرض السعر %s من %s. أعلى إجمالي: %s', $s['no'], (string)$me['name'], ql_money(ql_top($s), $s['cur']), '#' . (int)$d['id']]); }
    return $l;
}

function ql_revoke(array $d): bool
{
    $st = db()->prepare('UPDATE quote_links SET revoked_at = NOW() WHERE deal_id = ? AND workspace_id = ? AND revoked_at IS NULL'); $st->execute([(int)$d['id'], (int)ws('id')]);
    if ($st->rowCount()) log_activity('crm.quote_off', (string)$d['title']);
    return $st->rowCount() > 0;
}

function ql_event(int $id, string $kind, string $a = ''): void
{
    $c = db()->prepare('SELECT COUNT(*) FROM quote_events WHERE link_id = ?'); $c->execute([$id]); if ((int)$c->fetchColumn() >= 500 && in_array($kind, ['on', 'off', 'qty', 'open', 'device'], true)) return; // الأسئلة والموافقة تُحفظ دائمًا، ولكل منهما حده
    db()->prepare('INSERT INTO quote_events (link_id, kind, body) VALUES (?, ?, ?)')->execute([$id, $kind, mb_substr($a, 0, 1000)]);
}

function ql_event_text(array $e): string
{
    $b = (string)$e['body'];
    switch ($e['kind']) {
        case 'created': return t('أنشأت الرابط'); case 'updated': return t('حدّثت العرض'); case 'first': return t('فُتح العرض أول مرة'); case 'open': return t('فُتح العرض مرة أخرى'); case 'device': return t('فُتح العرض من جهاز آخر');
        case 'off': return t('أوقف العميل بند «%s»', $b); case 'on': return t('أضاف العميل بند «%s»', $b); case 'qty': [$x, $y] = array_pad(explode("\n", $b), 2, ''); return t('غيّر العميل كمية «%s» إلى %s', $x, $y);
        case 'hold': return t('أرسله %s للاعتماد', $b); case 'pass': return t('اعتمده %s', $b); case 'back': [$x, $y] = array_pad(explode("\n", $b, 2), 2, ''); return t('أعاده %s للتعديل: %s', $x, $y);
        case 'no': return $b !== '' ? t('اعتذر العميل: %s', $b) : t('اعتذر العميل عن العرض'); case 'renew': return t('طلب العميل تجديد العرض');
        case 'ask': return t('سؤال من العميل: %s', $b); case 'accept': return t('وافق على العرض: %s', $b);
    }
    return '';
}

/* ---------- جهة العميل ---------- */

function ql_public(string $tok): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $tok)) return null;
    $st = db()->prepare('SELECT q.*, UNIX_TIMESTAMP(q.expires_at) exp, d.lead_id, l.owner_id lowner, l.name lname FROM quote_links q JOIN crm_deals d ON d.id = q.deal_id AND d.workspace_id = q.workspace_id JOIN crm_leads l ON l.id = d.lead_id AND l.workspace_id = d.workspace_id WHERE q.token_hash = ? AND q.revoked_at IS NULL');
    $st->execute([hash('sha256', $tok)]); return $st->fetch() ?: null;
}

/** عضو الشركة الذي يعاين رابطه: لا تُسجَّل زيارته ولا يستطيع الموافقة */
function ql_member(int $wid): bool
{
    if (!empty($_SESSION['impersonator'])) return true; $u = (int)(current_user()['id'] ?? 0); if (!$u) return false;
    $st = db()->prepare('SELECT 1 FROM workspace_users WHERE workspace_id = ? AND user_id = ?'); $st->execute([$wid, $u]); return (bool)$st->fetchColumn();
}

/** إشعار لمنشئ الرابط إن بقي عضوًا، وإلا لمسؤول العميل، وإلا للمديرين */
function ql_tell(array $l, string $kind, array $body): void
{
    ai_as_workspace((int)$l['workspace_id'], function () use ($l, $kind, $body) {
        $to = null; $st = db()->prepare("SELECT 1 FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'");
        foreach ([(int)$l['created_by'], (int)$l['lowner']] as $u) { if (!$u) continue; $st->execute([(int)$l['workspace_id'], $u]); if ($st->fetchColumn()) { $to = $u; break; } }
        crm_notify($to, (int)$l['lead_id'], $kind, $body);
    });
}

function ql_note(array $l, string $body): void { db()->prepare("INSERT INTO crm_acts (workspace_id, lead_id, user_id, kind, body) VALUES (?, ?, NULL, 'note', ?)")->execute([(int)$l['workspace_id'], (int)$l['lead_id'], note_fit($body, 2000)]); }

/** نبضة القراءة كل بضع ثوان: الوقت لكل قسم، والاختيار الحالي. الوقت محدود بما مر فعلًا منذ آخر نبضة للجهاز */
function ql_beat(array $l, array $p): void
{
    $v = ql_txt($p['v'] ?? '', 40); if (!preg_match('/^[a-f0-9]{16,40}$/', $v)) return; $h = substr(hash('sha256', $l['id'] . '|' . $v), 0, 12); $D = db(); $D->beginTransaction(); $tell = false;
    try {
        $st = $D->prepare('SELECT *, UNIX_TIMESTAMP() now FROM quote_links WHERE id = ? AND revoked_at IS NULL FOR UPDATE'); $st->execute([(int)$l['id']]); $r = $st->fetch(); if (!$r) { $D->rollBack(); return; }
        $now = (int)$r['now']; $dv = (array)json_decode((string)$r['devices'], true); $sec = (array)json_decode((string)$r['secs'], true); $last = (int)($dv[$h] ?? 0); $opens = (int)$r['opens'];
        if (!$last || $now - $last > 600) { if ($last || count($dv) < 50) { $k = !$opens ? 'first' : ($last ? 'open' : 'device'); $opens++; ql_event((int)$r['id'], $k); $tell = $k === 'first'; } $gap = 15; } else $gap = min(20, $now - $last + 2);
        if ($last || count($dv) < 50) $dv[$h] = $now;
        $in = json_decode(ql_txt($p['s'] ?? '', 400), true); foreach (is_array($in) ? $in : [] as $k => $n) if (in_array($k, QL_SECS, true) && is_numeric($n) && $n > 0 && $gap > 0) { $n = (int)min($gap, round((float)$n)); $gap -= $n; $sec[$k] = (int)($sec[$k] ?? 0) + $n; }
        $pick = $r['pick']; $tot = $r['last_total']; $new = json_decode(ql_txt($p['pick'] ?? '', 6000), true);
        if (is_array($new) && !$r['accepted_at'] && (int)($p['rev'] ?? 0) === (int)$r['rev']) {
            $s = json_decode((string)$r['data'], true); $old = (array)json_decode((string)$pick, true); $by = (array)($old['d'] ?? []); $a = ql_calc($s, is_array($by[$h] ?? null) ? $by[$h] : null); $b = ql_calc($s, $new); // المقارنة باختيار الجهاز نفسه: الرابط قد يفتحه أكثر من شخص
            $c = $D->prepare("SELECT COUNT(*) FROM quote_events WHERE link_id = ? AND kind IN ('on','off','qty') AND created_at > NOW() - INTERVAL 1 MINUTE"); $c->execute([(int)$r['id']]); $left = 20 - (int)$c->fetchColumn();
            if ($a['on'] !== $b['on'] || $a['q'] != $b['q'] || !isset($old['on'])) { $tot = $b['total']; $me = ['on' => $b['on'], 'q' => (object)$b['q']]; unset($by[$h]); $by = array_slice($by, -9, null, true) + [$h => $me]; $pick = json_encode($me + ['d' => $by]); } else $left = 0;
            foreach ($s['items'] as $i => $x) { $n = mb_substr($x['t'], 0, 80); $o1 = in_array($i, $a['on'], true); $o2 = in_array($i, $b['on'], true); if ($left <= 0) break; if ($o1 !== $o2) { $left--; ql_event((int)$r['id'], $o2 ? 'on' : 'off', $n); } elseif ($o2 && $a['q'][$i] != $b['q'][$i]) { $left--; ql_event((int)$r['id'], 'qty', $n . "\n" . rtrim(rtrim(number_format($b['q'][$i], 3, '.', ''), '0'), '.')); } }
        }
        $D->prepare('UPDATE quote_links SET opens = ?, devices = ?, secs = ?, pick = ?, last_total = ?, last_sec = ?, last_seen_at = ' . (!empty($p['bye']) ? 'NOW() - INTERVAL ' . QL_NOW . ' SECOND' : 'NOW()') . ' WHERE id = ?')
            ->execute([$opens, json_encode($dv), json_encode($sec), $pick, $tot, in_array($p['at'] ?? '', QL_SECS, true) ? $p['at'] : null, (int)$r['id']]);
        $D->commit();
    } catch (Throwable $e) { if ($D->inTransaction()) $D->rollBack(); throw $e; }
    if ($tell) ql_tell($l, 'quote', ['فتح العميل %s عرض السعر الآن.', (string)$l['lname']]);
}

/** التوقيع المرسوم: صورة PNG بمقاس 600×200 وحد 200 ك.ب، يُعاد ترميزها هنا فلا يُحفظ ما أرسله الزائر كما هو. فارغ = لم يوقّع، وما يُشك فيه يُرفض */
function ql_sig($v): string
{
    if ($v === null || $v === '') return ''; $bad = new RuntimeException(t('تعذّرت قراءة التوقيع. امسحه وارسمه مرة أخرى، أو أكمل بدونه.'));
    if (!is_string($v) || strlen($v) > 273100 || strncmp($v, 'data:image/png;base64,', 22) !== 0) throw $bad;
    $b = base64_decode(substr($v, 22), true); if ($b === false || strlen($b) > 204800 || strncmp($b, "\x89PNG\r\n\x1a\n", 8) !== 0) throw $bad;
    $z = @getimagesizefromstring($b); if (!$z || $z[0] !== 600 || $z[1] !== 200 || $z[2] !== IMAGETYPE_PNG) throw $bad;
    $im = @imagecreatefromstring($b); if (!$im) throw $bad; $o = imagecreatetruecolor(600, 200); imagefill($o, 0, 0, imagecolorallocate($o, 255, 255, 255)); imagecopy($o, $im, 0, 0, 0, 0, 600, 200); imagetruecolortopalette($o, false, 16);
    ob_start(); imagepng($o, null, 9); $p = (string)ob_get_clean(); if ($p === '' || strlen($p) > 204800) throw $bad; return base64_encode($p);
}
/** التوقيع المحفوظ لعرضه داخل صفحة العرض نفسها، لا برابط مستقل */
function ql_sig_src(array $l): string { $s = (json_decode((string)$l['pick'], true) ?: [])['sig'] ?? ''; return is_string($s) && $s !== '' && preg_match('~^[A-Za-z0-9+/]+=*$~D', $s) ? 'data:image/png;base64,' . $s : ''; }
function ql_accept(array $l, array $p): array
{
    $n = trim((string)preg_replace('/\s+/u', ' ', ql_txt($p['name'] ?? '', 120))); if (mb_strlen($n) < 3) throw new RuntimeException(t('اكتب اسمك الكامل.'));
    $pk = json_decode(ql_txt($p['pick'] ?? '', 6000), true); if (!is_array($pk)) throw new RuntimeException(t('طلب غير صحيح.'));
    $s = json_decode((string)$l['data'], true); $c = ql_calc($s, $pk);
    if (!is_numeric($p['total'] ?? null) || abs((float)$p['total'] - $c['total']) > 0.0001) throw new RuntimeException(t('تغيّر العرض بعد أن فتحته. حدّث الصفحة وراجعه.')); // ما وافق عليه هو ما رآه
    if (!$c['on']) throw new RuntimeException(t('اختر بندًا واحدًا على الأقل.'));
    $sg = ql_sig($p['sig'] ?? '');
    $u = db()->prepare('UPDATE quote_links SET accepted_at = NOW(), accepted_name = ?, last_total = ?, pick = ? WHERE id = ? AND rev = ? AND hold = 0 AND accepted_at IS NULL AND revoked_at IS NULL AND expires_at > NOW()');
    $u->execute([$n, $c['total'], json_encode(['on' => $c['on'], 'q' => (object)$c['q']] + ($sg !== '' ? ['sig' => $sg] : [])), (int)$l['id'], (int)($p['rev'] ?? 0)]);
    if (!$u->rowCount()) throw new RuntimeException(t('تغيّر العرض بعد أن فتحته. حدّث الصفحة وراجعه.'));
    $m = ql_money($c['total'], (string)$s['cur']); ql_event((int)$l['id'], 'accept', $n . ' · ' . $m); ql_note($l, note('وافق %s على عرض السعر %s. الإجمالي: %s', note_raw($n), (string)$s['no'], $m)); ql_tell($l, 'quote', ['وافق %s على عرض السعر. الإجمالي: %s', $n, $m]); return $c;
}

/** حدث من العميل مرة واحدة في المدة: اعتذار أو طلب تجديد. false = سُجّل من قبل */
function ql_once(array $l, string $kind, string $body, int $hours): bool
{
    $D = db(); $D->beginTransaction();
    try {
        $D->prepare('SELECT id FROM quote_links WHERE id = ? FOR UPDATE')->execute([(int)$l['id']]);
        $c = $D->prepare('SELECT 1 FROM quote_events WHERE link_id = ? AND kind = ? AND created_at > NOW() - INTERVAL ' . $hours . " HOUR AND id > COALESCE((SELECT MAX(id) FROM quote_events x WHERE x.link_id = ? AND x.kind = 'updated'), 0) LIMIT 1"); $c->execute([(int)$l['id'], $kind, (int)$l['id']]);
        if ($c->fetchColumn()) { $D->commit(); return false; }
        ql_event((int)$l['id'], $kind, $body); $D->commit(); return true;
    } catch (Throwable $e) { if ($D->inTransaction()) $D->rollBack(); throw $e; }
}
/** العميل لا يناسبه العرض الآن. يبقى الرابط مفتوحًا فقد يعود ويوافق */
function ql_decline(array $l, array $p): void
{
    $w = ql_txt($p['why'] ?? '', 500); if (!ql_once($l, 'no', $w, 24)) return; $n = (string)$l['lname'];
    ql_note($l, $w !== '' ? note('اعتذر العميل عن عرض السعر: %s', note_raw($w)) : note('اعتذر العميل عن عرض السعر.'));
    ql_tell($l, 'quote', $w !== '' ? ['اعتذر %s عن عرض السعر. السبب: %s', $n, $w] : ['اعتذر %s عن عرض السعر.', $n]);
}
/** طلب تجديد عرض انتهت صلاحيته: تنبيه واحد في اليوم */
function ql_renew(array $l): void
{
    if (!ql_once($l, 'renew', '', 24)) return;
    ql_note($l, note('طلب العميل تجديد عرض السعر المنتهي.')); ql_tell($l, 'quote', ['طلب %s تجديد عرض السعر المنتهي.', (string)$l['lname']]);
}
/** رابط لا يُفتح الآن: السبب، وبيانات الشركة، وزر طلب التجديد إن انتهت الصلاحية */
function ql_closed(int $code, string $msg, array $s, string $tok = '', bool $done = false): void
{
    while (ob_get_level() > 0) @ob_end_clean(); http_response_code($code); header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; font-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
    echo '<!doctype html><html lang="' . lang() . '" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . e($msg) . '</title><link rel="stylesheet" href="' . e(base_url() . '/assets/quote-view.css?v=' . asset_v('assets/quote-view.css')) . '"></head>'
        . '<body style="--g:' . e((string)$s['col']) . ';--gi:' . e(pub_ink((string)$s['col'])) . '"><main class="cl"><div class="card"><b dir="auto">' . e((string)$s['co']) . '</b><h1 role="' . ($done ? 'status' : 'alert') . '">' . e($msg) . '</h1>'
        . ($tok !== '' ? '<form method="post" action="' . e(url('quote_view', ['t' => $tok])) . '"><input type="hidden" name="a" value="renew"><button class="pb">' . e(t('اطلب تجديد العرض')) . '</button></form>' : '')
        . ((string)($s['from'] ?? '') !== '' ? '<p class="from" dir="auto">' . nl2br(e((string)$s['from'])) . '</p>' : '') . '</div></main></body></html>'; exit;
}

function ql_ask(array $l, array $p): void
{
    $q = ql_txt($p['q'] ?? '', 1000); if (mb_strlen($q) < 3) throw new RuntimeException(t('اكتب سؤالك أولًا.'));
    $D = db(); $D->beginTransaction();
    try { // قفل الرابط: أسئلة متزامنة لا تتجاوز الحد
        $D->prepare('SELECT id FROM quote_links WHERE id = ? FOR UPDATE')->execute([(int)$l['id']]); $c = $D->prepare("SELECT COUNT(*) a, SUM(created_at > NOW() - INTERVAL 1 HOUR) h FROM quote_events WHERE link_id = ? AND kind = 'ask'"); $c->execute([(int)$l['id']]); $n = $c->fetch();
        $c = $D->prepare("SELECT 1 FROM quote_events WHERE link_id = ? AND kind = 'ask' AND BINARY body = ? AND created_at > NOW() - INTERVAL 5 MINUTE LIMIT 1"); $c->execute([(int)$l['id'], $q]); if ($c->fetchColumn()) { $D->commit(); return; } // ضغطة ثانية: وصل السؤال من قبل
        if ((int)$n['h'] >= 10 || (int)$n['a'] >= 100) throw new RuntimeException(t('وصلت أسئلتك. انتظر الرد قبل إرسال المزيد.')); ql_event((int)$l['id'], 'ask', $q); $D->commit();
    } catch (Throwable $e) { if ($D->inTransaction()) $D->rollBack(); throw $e; }
    ql_note($l, note('سؤال عن عرض السعر: %s', note_raw($q))); ql_tell($l, 'quote', ['سؤال من %s عن عرض السعر: %s', (string)$l['lname'], $q]);
}

/* ---------- متابعة العضو ---------- */

function ql_track_html(array $l, array $d): string
{
    $s = json_decode((string)$l['data'], true); $sec = array_map('intval', (array)json_decode((string)$l['secs'], true)); $N = ['intro' => t('المقدمة'), 'items' => t('البنود والأسعار'), 'steps' => t('مراحل التنفيذ'), 'faq' => t('الأسئلة'), 'sum' => t('الإجمالي والموافقة')];
    $live = $l['seen'] && (int)$l['now'] - (int)$l['seen'] < QL_NOW; $max = max(1, ...array_values($sec ?: [1])); $wa = crm_wa_digits((string)$d['lphone']); $ph = strlen($wa) > 7 ? $wa : '';
    $ev = db()->prepare('SELECT * FROM quote_events WHERE link_id = ? ORDER BY id DESC LIMIT 60'); $ev->execute([(int)$l['id']]); $E = $ev->fetchAll();
    $of = []; foreach ($E as $x) if ($x['kind'] === 'off') $of[$x['body']] = ($of[$x['body']] ?? 0) + 1; arsort($of); $pk = json_decode((string)$l['pick'], true); $tip = '';
    if (!$l['accepted_at'] && $of && reset($of) > 1) { $k = (string)key($of); foreach ($s['items'] as $i => $x) if (mb_substr($x['t'], 0, 80) === $k && is_array($pk) && !in_array($i, (array)$pk['on'], true)) $tip = $k; }
    ob_start(); ?>
    <?php if ($l['accepted_at']): ?><div class="ql-st ok"><?= ui_icon('check', 'w-5 h-5') ?><div><b><?= t('وافق %s على العرض', '<bdi>' . e((string)$l['accepted_name']) . '</bdi>') ?></b><span><bdi dir="ltr"><?= e(fmt_date((string)$l['accepted_at'], 'd/m/Y h:i A')) ?></bdi></span></div></div>
    <?php elseif ($live): ?><div class="ql-st on"><i></i><div><b><?= e(t('العميل يشاهد العرض الآن')) ?></b><?php if (isset($N[$l['last_sec']])): ?><span><?= e(t('وصل إلى قسم: %s', $N[$l['last_sec']])) ?></span><?php endif; ?></div><?php if ($ph): ?><a target="_blank" rel="noopener noreferrer" href="https://wa.me/<?= e($ph) ?>"><?= e(t('راسله على واتساب')) ?></a><?php endif; ?></div>
    <?php elseif (!$l['opens']): ?><div class="ql-st"><?= ui_icon('clock', 'w-5 h-5') ?><div><b><?= e(t('لم يفتح العميل العرض بعد')) ?></b><span><?= e(t('سيصلك إشعار عند أول فتح.')) ?></span></div></div><?php endif; ?>
    <?php if ((int)$l['exp'] < (int)$l['now'] && !$l['accepted_at']): ?><div class="ql-st bad"><?= ui_icon('alert', 'w-5 h-5') ?><div><b><?= e(t('انتهت صلاحية العرض')) ?></b><span><?= e(t('اختر تاريخًا جديدًا واحفظ ليعمل الرابط نفسه.')) ?></span></div></div><?php endif; ?>
    <dl class="ql-k card"><div><dt><?= e(t('مرات الفتح')) ?></dt><dd><?= (int)$l['opens'] ?></dd></div><div><dt><?= e(t('وقت القراءة')) ?></dt><dd><?= e(ql_dur(array_sum($sec))) ?></dd></div><div><dt><?= e(t('الأجهزة')) ?></dt><dd><?= count((array)json_decode((string)$l['devices'], true)) ?></dd></div><div><dt><?= e($l['accepted_at'] ? t('الإجمالي الموافَق عليه') : t('آخر إجمالي اختاره')) ?></dt><dd><bdi><?= e($l['last_total'] === null ? '-' : ql_money((float)$l['last_total'], (string)$s['cur'])) ?></bdi></dd></div></dl>
    <?php if ($tip !== ''): ?><p class="ql-tip"><?= e(t('أوقف العميل بند «%s» أكثر من مرة. قد يناسبه سعر أقل أو بديل أصغر.', $tip)) ?></p><?php endif; ?>
    <div class="ql-2"><section class="card"><h2><?= e(t('وقت القراءة في كل قسم')) ?></h2><?php if (!array_sum($sec)): ?><p class="mi-mu"><?= e(t('يظهر هنا بعد أن يفتح العميل العرض.')) ?></p><?php endif; ?><?php foreach ($N as $k => $n) if (!empty($sec[$k])): ?><div class="ql-b"><span><?= e($n) ?></span><i style="--w:<?= round($sec[$k] / $max * 100) ?>%"></i><b><?= e(ql_dur($sec[$k])) ?></b></div><?php endif; ?></section>
    <section class="card"><h2><?= e(t('ما حدث')) ?></h2><ul class="ql-l"><?php foreach ($E as $x): ?><li><span dir="auto"><?= e(ql_event_text($x)) ?></span><time><bdi dir="ltr"><?= e(fmt_date((string)$x['created_at'], 'd/m/Y h:i A')) ?></bdi></time></li><?php endforeach; ?></ul></section></div>
    <?php return (string)ob_get_clean();
}
