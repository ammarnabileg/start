<?php
/** رحلة العميل وشبكة علاقاته ومراجعة الجدد بالسحب. كل استعلام داخل الشركة، والعضو يرى عملاءه وغير المسندين فقط */
function lj_own(int $uid, string $a = 'l'): string { return can('crm.manage') ? '' : " AND ($a.owner_id = $uid" . crm_free_sql("$a.owner_id") . ')'; }
function lj_fresh_where(int $uid): string { return "l.workspace_id = ? AND l.stage = 'new' AND l.pipeline = 'sales' AND l.last_contact_at IS NULL AND l.next_at IS NULL" . lj_own($uid); }
function lj_fresh_n(int $wid, int $uid): int { $q = db()->prepare('SELECT COUNT(*) FROM crm_leads l WHERE ' . lj_fresh_where($uid)); $q->execute([$wid]); return (int)$q->fetchColumn(); }
function lj_fresh(int $wid, int $uid): array
{
    $q = db()->prepare('SELECT l.* FROM crm_leads l WHERE ' . lj_fresh_where($uid) . ' ORDER BY l.id DESC LIMIT 60'); $q->execute([$wid]);
    return ['ok' => true, 'items' => array_map(function ($r) { $c = crm_lead_card($r); return ['id' => $c['id'], 'n' => $c['name'], 's' => implode(' · ', array_filter([$c['title'], $c['company']])), 'r' => array_values(array_filter([[t('المصدر'), $c['src']], [t('أُضيف في'), $c['added']], [t('الجوال'), $c['phone'], 1], [t('البريد'), $c['email'], 1], [t('الدولة'), $c['country']]], function ($x) { return $x[1] !== ''; })), 'p' => mb_strimwidth(trim((string)$r['note']), 0, 260, '…'), 'u' => url('prospects', ['lead' => $c['id']])]; }, $q->fetchAll())];
}
/** الرحلة من أول يوم: الإضافة، ثم كل تواصل وانتقال، ثم إغلاق الصفقات */
function lj_journey(array $l): array
{
    $wid = (int)ws('id'); $id = (int)$l['id']; $K = crm_act_kinds(); $sg = crm_stages(); $E = [[(string)$l['created_at'], 'add', t('أُضيف العميل'), crm_sources()[$l['source']] ?? '', '']];
    $q = db()->prepare('SELECT * FROM (SELECT a.id, a.kind, a.body, a.created_at, u.name who FROM crm_acts a LEFT JOIN users u ON u.id = a.user_id WHERE a.workspace_id = ? AND a.lead_id = ? ORDER BY a.id DESC LIMIT 150) x ORDER BY id'); $q->execute([$wid, $id]);
    foreach ($q->fetchAll() as $a) $E[] = [(string)$a['created_at'], (string)$a['kind'], (string)($K[$a['kind']][1] ?? t('نشاط')), mb_strimwidth(trim((string)preg_replace('/\s+/u', ' ', crm_act_tr((string)$a['body']))), 0, 320, '…'), (string)$a['who']];
    $q = db()->prepare("SELECT title, value, status, closed_at FROM crm_deals WHERE workspace_id = ? AND lead_id = ? AND status IN ('won','lost') AND closed_at IS NOT NULL LIMIT 40"); $q->execute([$wid, $id]);
    foreach ($q->fetchAll() as $d) $E[] = [(string)$d['closed_at'], $d['status'], $d['status'] === 'won' ? t('صفقة رابحة') : t('صفقة خاسرة'), trim($d['title'] . ((float)$d['value'] > 0 ? ' · ' . number_format((float)$d['value']) : '')), ''];
    foreach ($E as $i => $x) $E[$i][5] = $i; usort($E, function ($a, $b) { return strcmp($a[0], $b[0]) ?: $a[5] <=> $b[5]; }); $t0 = strtotime($E[0][0]);
    return ['ok' => true, 'n' => (string)$l['name'], 'st' => (string)($sg[$l['stage']] ?? ''), 'items' => array_map(function ($x) use ($t0) { return ['k' => $x[1], 't' => $x[2], 'b' => $x[3], 'w' => $x[4], 'd' => fmt_date($x[0], 'd/m/Y H:i'), 'g' => (int)floor((strtotime($x[0]) - $t0) / 86400)]; }, $E)];
}
/** الشبكة: زملاء العميل في شركته، ومن أحاله ومن أحالهم، والشركة موردًا أو موزعًا، ومن يرتبط بها */
function lj_net(array $l, int $uid): array
{
    $wid = (int)ws('id'); $id = (int)$l['id']; $cid = (int)$l['company_id']; $co = trim((string)$l['company']); $dom = ''; $N = []; $E = []; $own = lj_own($uid); $sg = crm_stages();
    if ($cid) { $q = db()->prepare('SELECT name, domain FROM crm_companies WHERE id = ? AND workspace_id = ?'); $q->execute([$cid, $wid]); if ($c = $q->fetch()) { $co = (string)$c['name'] ?: $co; $dom = (string)$c['domain']; } }
    $add = function (string $k, string $ty, string $n, string $s, string $u, string $to) use (&$N, &$E) { if (!isset($N[$k])) $N[$k] = ['id' => $k, 'ty' => $ty, 'n' => $n, 's' => $s, 'u' => $u]; if ($to !== '' && $to !== $k) $E[$to . '|' . $k] = [$to, $k]; };
    $add('l' . $id, 'me', (string)$l['name'], (string)$l['title'], '', ''); if ($co !== '') $add('co', 'co', $co, $dom, $cid ? url('crm', ['open' => $cid]) : '', 'l' . $id);
    $hub = $co !== '' ? 'co' : 'l' . $id; $row = function (array $r) { return url('prospects', ['lead' => (int)$r['id']]); };
    if ($co !== '') { $q = db()->prepare("SELECT l.id, l.name, l.title, l.stage FROM crm_leads l WHERE l.workspace_id = ? AND l.id <> ? AND (" . ($cid ? 'l.company_id = ' . $cid . ' OR ' : '') . "l.company = ?)$own ORDER BY l.id DESC LIMIT 12"); $q->execute([$wid, $id, (string)$l['company'] ?: $co]); foreach ($q->fetchAll() as $r) $add('l' . $r['id'], 'p', (string)$r['name'], (string)$r['title'] ?: (string)($sg[$r['stage']] ?? ''), $row($r), 'co'); }
    $q = db()->prepare("SELECT l.id, l.name, l.company, l.referred_by FROM crm_leads l WHERE l.workspace_id = ? AND (l.referred_by = ? OR l.id = ?)$own LIMIT 9"); $q->execute([$wid, $id, (int)($l['referred_by'] ?? 0)]); foreach ($q->fetchAll() as $r) if ((int)$r['id'] !== $id) $add('l' . $r['id'], 'r', (string)$r['name'], (int)$r['referred_by'] === $id ? t('أحاله هذا العميل') : t('أحال هذا العميل'), $row($r), 'l' . $id);
    if ($co !== '' && module_enabled('vendors') && can('vendors.view')) try { vendors_db6(); if ($dom === '' && preg_match('/@([a-z0-9.-]+)$/i', (string)$l['email'], $m) && !preg_match('/^(gmail|hotmail|outlook|yahoo|icloud|live|aol|proton|protonmail)\./i', $m[1])) $dom = strtolower($m[1]);
        $q = db()->prepare('SELECT id, name, is_vendor, is_dist FROM vendors WHERE workspace_id = ? AND (LOWER(name) = LOWER(?) OR (? <> \'\' AND domain = ?)) LIMIT 1'); $q->execute([$wid, $co, $dom, preg_replace('/^www\./', '', $dom)]);
        if ($v = $q->fetch()) { $vid = (int)$v['id']; $vu = url('vendors') . '#v='; $add('v' . $vid, 'v', (string)$v['name'], empty($v['is_vendor']) && !empty($v['is_dist']) ? t('موزّع مسجّل') : t('مورد مسجّل'), $vu . $vid, 'co');
            $q = db()->prepare('SELECT id, name, title, email FROM vendor_contacts WHERE workspace_id = ? AND vendor_id = ? ORDER BY id LIMIT 8'); $q->execute([$wid, $vid]); foreach ($q->fetchAll() as $r) $add('c' . $r['id'], 'c', (string)$r['name'], (string)$r['title'], $vu . $vid, 'v' . $vid);
            $q = db()->prepare('SELECT v.id, v.name, k.vendor_id FROM vendor_links k JOIN vendors v ON v.id = IF(k.vendor_id = ?, k.dist_id, k.vendor_id) WHERE (k.vendor_id = ? OR k.dist_id = ?) AND v.workspace_id = ? LIMIT 8'); $q->execute([$vid, $vid, $vid, $wid]); foreach ($q->fetchAll() as $r) $add('v' . $r['id'], 'd', (string)$r['name'], (int)$r['vendor_id'] === $vid ? t('موزّع له') : t('مورد له'), $vu . $r['id'], 'v' . $vid); }
    } catch (Throwable $e) { error_log('lead net: ' . $e->getMessage()); }
    return ['ok' => true, 'hub' => $hub, 'nodes' => array_values($N), 'edges' => array_values($E)];
}
function lj_words(): string
{
    return json_encode(['jr' => t('رحلة العميل'), 'net' => t('شبكة العلاقات'), 'day' => t('اليوم %s'), 'first' => t('أول يوم'), 'of' => t('%1$s من %2$s'), 'play' => t('تشغيل الرحلة'), 'stop' => t('إيقاف'), 'drag' => t('اسحب المؤشر لتمشي على الرحلة'), 'err' => t('تعذّر التحميل. أعد المحاولة.'), 'close' => t('إغلاق'), 'one' => t('لا علاقات مسجّلة لهذا العميل بعد. تظهر هنا حين تسجّل شركته أو زملاءه أو من أحاله.'), 'by' => t('بواسطة %s'),
        'ty' => ['me' => t('هذا العميل'), 'co' => t('الشركة'), 'p' => t('عملاء في الشركة'), 'r' => t('إحالات'), 'v' => t('مورد أو موزّع'), 'c' => t('أشخاص لدى المورد'), 'd' => t('شركات مرتبطة به')], 'idle' => t('%s يومًا بلا تواصل'), 'won' => t('تم الفوز'),
        'dk' => dk_words() + ['h' => t('مراجعة العملاء الجدد'), 'keep' => t('مهم، تابعه غدًا'), 'drop' => t('غير مناسب'), 'open' => t('فتح الملف'), 'zero' => t('راجعت كل العملاء الجدد.')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
}
/** كلمات بطاقات السحب المشتركة */
function dk_words(): array { return ['left' => t('بقي %s'), 'undo' => t('تراجع'), 'skip' => t('لاحقًا'), 'close' => t('إغلاق'), 'err' => t('لم يُحفظ. أُعيدت البطاقة.'), 'hint' => t('اسحب البطاقة يمينًا أو يسارًا، أو استخدم الأسهم.'), 'sum' => t('راجعت %s'), 'load' => t('جارٍ التحميل…')]; }
