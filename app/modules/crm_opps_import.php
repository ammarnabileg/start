<?php
/** استيراد فرص من ملف: خطة تُعرض أولًا، ثم تُنفّذ كما عُرضت. لا يعدّل فرصة موجودة، ولا يغيّر مرحلة عميل موجود */

/** اسم للمقارنة: دون حالة أحرف ولا تشكيل ولا مسافات زائدة */
function opi_key(string $s): string { return trim((string)preg_replace('/\s+/u', ' ', mb_strtolower(crm_ar_norm($s)))); }
/** نص ضاع ترميزه فصار علامات استفهام */
function opi_lost(string $s): bool { return preg_match('/\?{3,}/', $s) === 1 || !preg_match('/[\p{L}\p{N}]/u', $s); }

/** الحالة كما كتبها الملف: [حالة الفرصة، هل نعرفها] */
function opi_status(string $s): array
{
    $k = opi_key($s); if ($k === '') return ['open', true];
    foreach (['skip' => '/not particip|no bid|did not bid|missed|out of scope|cancel|withdr|regret|لم نشارك|فات|خارج النطاق|ملغ|اعتذر/u', 'lost' => '/\blost\b|not award|reject|خسر|مرفوض|لم ترس/u', 'won' => '/\bwon\b|\bwin\b|\bawarded\b|رابح|كسب|رست علينا|ترسيه لنا/u', 'open' => '/submit|dis+cus|open|new|progress|pending|review|prepar|negotiat|quot|proposal|مفتوح|مقدم|قيد|تحت|جديد|مراجعه|تفاوض/u'] as $st => $re) if (preg_match($re, $k)) return [$st, true];
    return ['open', false];
}

/** هل يكتب العمود الشهر قبل اليوم؟ يُعرف من التواريخ التي لا تحتمل إلا قراءة واحدة، واليوم أولًا عند التعادل */
function opi_mdy(array $vals): bool
{
    $a = $b = 0; foreach ($vals as $v) if (preg_match('~^\s*(\d{1,2})[/.\-](\d{1,2})[/.\-]\d{2,4}~', (string)$v, $m)) { if ((int)$m[1] > 12) $a++; elseif ((int)$m[2] > 12) $b++; } return $b > $a;
}
function opi_date(string $v, bool $mdy): ?string
{
    $v = trim(strtr($v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
    if (preg_match('/^\d{5}(\.\d+)?$/', $v) && (int)$v > 40000 && (int)$v < 60000) return gmdate('Y-m-d', ((int)$v - 25569) * 86400); // رقم تاريخ Excel
    if (preg_match('~^(\d{4})[-/](\d{1,2})[-/](\d{1,2})~', $v, $m)) [$y, $mo, $d] = [(int)$m[1], (int)$m[2], (int)$m[3]];
    elseif (preg_match('~^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4}|\d{2})(?!\d)~', $v, $m)) { [$d, $mo, $y] = $mdy ? [(int)$m[2], (int)$m[1], (int)$m[3]] : [(int)$m[1], (int)$m[2], (int)$m[3]]; if ($mo > 12) [$d, $mo] = [$mo, $d]; if ($y < 100) $y += 2000; }
    else { $x = opp_dates($v, date('Y-m-d')); return $x[0]['d'] ?? null; }
    return $y >= 2000 && $y <= 2045 && checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
}

/** الخطة: ماذا سيحدث لكل صف. $rows = [{client, title, our, ref, status, close, value, owner, note}] */
function opi_plan(array $rows, bool $manage, int $uid): array
{
    $wid = (int)ws('id'); $today = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d');
    $R = []; foreach (array_values($rows) as $i => $r) $R[$i] = is_array($r) ? array_map(function ($v) { return is_scalar($v) ? trim((string)$v) : ''; }, $r) : [];
    $mdy = opi_mdy(array_map(function ($r) { return $r['close'] ?? ''; }, $R));
    $q = db()->prepare('SELECT id, name, company, owner_id FROM crm_leads WHERE workspace_id = ?'); $q->execute([$wid]); $byN = $byC = $L = [];
    while ($l = $q->fetch()) { $L[(int)$l['id']] = $l; if (($k = opi_key((string)$l['name'])) !== '') $byN[$k][] = (int)$l['id']; if (($k = opi_key((string)$l['company'])) !== '') $byC[$k][] = (int)$l['id']; }
    $q = db()->prepare("SELECT our_ref FROM crm_deals WHERE workspace_id = ? AND our_ref <> ''"); $q->execute([$wid]); $have = []; foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $v) $have[opi_key((string)$v)] = 1;
    $q = db()->prepare('SELECT lead_id, title FROM crm_deals WHERE workspace_id = ?'); $q->execute([$wid]); $haveT = []; while ($x = $q->fetch(PDO::FETCH_NUM)) $haveT[$x[0] . '|' . opi_key((string)$x[1])] = 1;
    $mem = []; foreach (crm_members() as $m) { $k = opi_key((string)$m['name']); $mem[$k][] = (int)$m['id']; $f = strtok($k, ' '); if ($f !== false && $f !== $k) $mem[$f][] = (int)$m['id']; }
    $P = ['deals' => [], 'new' => [], 'bad' => [], 'same' => 0, 'odd' => [], 'who' => [], 'nodate' => 0, 'dates' => 0, 'mdy' => $mdy, 'tasks' => 0]; $seen = []; $old = [];
    foreach ($R as $i => $r) {
        $c = mb_substr((string)preg_replace('/\s+/u', ' ', $r['client'] ?? ''), 0, 255); $our = mb_substr($r['our'] ?? '', 0, 120); $ref = mb_substr($r['ref'] ?? '', 0, 120); $ti = mb_substr((string)preg_replace('/\s+/u', ' ', $r['title'] ?? ''), 0, 190);
        if ($c === '' && $ti === '' && $ref === '') continue; // صف فارغ أو فيه رقمنا وحده
        if ($c === '') { $P['bad'][] = [$i, 'noclient']; continue; } if (opi_lost($c)) { $P['bad'][] = [$i, 'lost']; continue; }
        if ($ti === '' || opi_lost($ti)) $ti = $our !== '' ? $our : $ref; if ($ti === '') { $P['bad'][] = [$i, 'notitle']; continue; }
        $ok = opi_key($our); if ($ok !== '' && isset($have[$ok])) { $P['same']++; continue; }
        $ck = opi_key($c); $n = $byN[$ck] ?? []; $ids = $n ?: ($byC[$ck] ?? []); // عميل باسم الجهة نفسها أولى من موظف فيها
        if (count($ids) > 1) { $P['bad'][] = [$i, 'many']; continue; }
        $lid = $ids[0] ?? 0; if ($lid && !crm_can_edit($L[$lid])) { $P['bad'][] = [$i, 'mate']; continue; }
        $id = $ok !== '' ? 'r' . $ok : 't' . $ck . '|' . opi_key($ti); if ($ok === '' && $lid && isset($haveT[$lid . '|' . opi_key($ti)])) { $P['same']++; continue; }
        if (isset($seen[$id])) { $P['bad'][] = [$i, 'twice']; continue; } $seen[$id] = 1;
        $v = ($r['value'] ?? '') === '' ? 0.0 : crm_num($r['value']); if ($v === false) { $P['bad'][] = [$i, 'value']; continue; }
        [$st, $kn] = opi_status($r['status'] ?? ''); if (!$kn) $P['odd'][mb_substr($r['status'], 0, 60)] = 1;
        $cl = null; if (($r['close'] ?? '') !== '') { $cl = opi_date($r['close'], $mdy); if ($cl) $P['dates']++; else $P['nodate']++; }
        $ow = 0; $on = mb_substr($r['owner'] ?? '', 0, 60); if ($on !== '' && $manage) { $o = array_unique($mem[opi_key($on)] ?? []); if (count($o) === 1) $ow = (int)reset($o); else $P['who'][$on] = 1; }
        $nt = mb_substr($r['note'] ?? '', 0, 4000); if (opi_lost($nt)) $nt = ''; $tk = [];
        if ($st === 'open' && $nt !== '') foreach (opp_dates($nt, $today) as $x) if ($x['d'] > $today && $x['d'] <= date('Y-m-d', strtotime($today . ' +730 days'))) $tk[$x['d']] = $x['t'];
        if (!$lid) $P['new'][$ck] = $P['new'][$ck] ?? $c; else $old[$lid] = 1;
        $P['tasks'] += count($tk);
        $P['deals'][] = ['i' => $i, 'lead' => $lid, 'ck' => $ck, 'title' => $ti, 'our' => $our, 'ref' => $ref, 'key' => opp_key($ref), 'st' => $st, 'phase' => mb_substr($r['status'] ?? '', 0, 60), 'close' => $cl, 'value' => (float)$v, 'owner' => $manage ? $ow : $uid, 'note' => $nt, 'tasks' => $tk];
    }
    // رقم العميل نفسه على فرصتين: يُنبَّه إليه ولا يُحذف شيء
    $g = []; foreach ($P['deals'] as $d) if ($d['key'] !== '') $g[$d['key']][] = $d['our'] !== '' ? $d['our'] : $d['title'];
    $dp = opp_dups($wid, array_map('strval', array_keys($g))); $P['dup'] = [];
    foreach ($g as $k => $a) { foreach ($dp[$k] ?? [] as $x) $a[] = $x['t'] !== '' ? $x['t'] : t('فرصة لدى زميل'); if (count($a) > 1) $P['dup'][] = [(string)$k, array_slice($a, 0, 4)]; }
    $P['old'] = count($old); $P['sig'] = sha1(json_encode([$P['deals'], $P['new']], JSON_UNESCAPED_UNICODE)); return $P;
}

/** ما يراه المستخدم قبل التأكيد */
function opi_public(array $P): array
{
    $c = array_count_values(array_column($P['deals'], 'st'));
    return ['new' => count($P['new']), 'old' => $P['old'], 'deals' => count($P['deals']), 'st' => ['open' => $c['open'] ?? 0, 'won' => $c['won'] ?? 0, 'lost' => $c['lost'] ?? 0, 'skip' => $c['skip'] ?? 0], 'same' => $P['same'], 'tasks' => $P['tasks'], 'dup' => array_slice($P['dup'], 0, 20), 'ndup' => count($P['dup']),
        'odd' => array_slice(array_map('strval', array_keys($P['odd'])), 0, 8), 'who' => array_slice(array_map('strval', array_keys($P['who'])), 0, 8), 'nodate' => $P['nodate'], 'mdy' => $P['dates'] ? $P['mdy'] : null, 'bad' => $P['bad'], 'sig' => $P['sig']];
}

/** تنفيذ الخطة كلها أو لا شيء منها */
function opi_apply(array $P, int $uid): void
{
    $wid = (int)ws('id'); $pdo = db(); $new = []; $touch = []; $utc = new DateTimeZone('UTC'); $tz = new DateTimeZone(site_timezone()); $pdo->beginTransaction();
    try {
        $own = []; $won = []; foreach ($P['deals'] as $d) if (!$d['lead']) { $own[$d['ck']] = ($own[$d['ck']] ?? 0) ?: $d['owner']; if ($d['st'] === 'won') $won[$d['ck']] = max($won[$d['ck']] ?? '', (string)$d['close']); }
        foreach ($P['new'] as $k => $n) { $l = crm_lead_upsert(['bulk' => 1, 'source' => 'import', 'name' => $n, 'company' => $n, 'owner_id' => $own[$k] ?: $uid]); $new[$k] = (int)$l['id'];
            if (isset($won[$k])) $pdo->prepare("UPDATE crm_leads SET stage = 'won', won_at = ? WHERE id = ? AND workspace_id = ?")->execute([$won[$k] !== '' && $won[$k] < date('Y-m-d') ? $won[$k] . ' 12:00:00' : date('Y-m-d H:i:s'), $new[$k], $wid]); }
        $ins = $pdo->prepare('INSERT INTO crm_deals (workspace_id, lead_id, owner_id, title, value, status, close_at, closed_at, ref, ref_key, our_ref, phase, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $tsk = $pdo->prepare('INSERT INTO crm_tasks (workspace_id, user_id, lead_id, title, due_at, created_by) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($P['deals'] as $d) {
            $id = $d['lead'] ?: $new[$d['ck']]; if (!isset($touch[$id])) { $l = crm_lead($id); if (!$l) throw new RuntimeException('lead gone'); if ($d['lead']) crm_past_sale($l, $d['value'], $d['st']); $touch[$id] = ['n' => 0, 'o' => (int)$l['owner_id']]; }
            $touch[$id]['n']++; $o = $d['owner'] ?: ($touch[$id]['o'] ?: $uid);
            $end = $d['st'] === 'open' ? null : ($d['close'] && $d['close'] < date('Y-m-d') ? $d['close'] . ' 12:00:00' : date('Y-m-d H:i:s'));
            $ins->execute([$wid, $id, $o, $d['title'], $d['value'], $d['st'], $d['close'], $end, $d['ref'], $d['key'], $d['our'], $d['phase'], $d['note']]);
            foreach ($d['tasks'] as $on => $tx) $tsk->execute([$wid, $o, $id, $tx, (new DateTime($on . ' 09:00', $tz))->setTimezone($utc)->format('Y-m-d H:i:s'), $uid]);
        }
        foreach ($touch as $id => $x) { crm_act_add($id, 'note', note_list(['💼 ', note('أُضيفت من ملف: %s فرصة.', $x['n'])], '')); crm_deals_rollup($id); }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
