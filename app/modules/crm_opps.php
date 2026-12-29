<?php
/** الفرص داخل ملف العميل: أرقامها، وكشف تكرارها، وفرص الشركة نفسها، والمواعيد المكتوبة في الملاحظات */

/** رقم الطلب للمقارنة: دون فواصل ولا بادئة مثل RFQ. أقل من 4 خانات لا يكفي للحكم بالتكرار */
function opp_key($ref): string
{
    $k = strtoupper(strtr(trim((string)$ref), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
    $k = (string)preg_replace('/[^\p{L}\p{N}]+/u', '', $k); $k = (string)preg_replace('/^(RFX|RFQ|RFP|REF|TENDER|NO)+(?=.*\d)/u', '', $k);
    return mb_strlen($k) < 4 || !preg_match('/\d/', $k) ? '' : mb_substr($k, 0, 80);
}

/** فرص أخرى بأرقام العملاء نفسها: [المفتاح => [...]]. عميل الزميل يُذكر دون بياناته */
function opp_dups(int $wid, array $keys): array
{
    $keys = array_values(array_unique(array_filter($keys, 'strlen'))); if (!$keys) return [];
    $q = db()->prepare('SELECT d.id, d.lead_id, d.title, d.our_ref, d.ref_key, l.name, l.company, l.owner_id FROM crm_deals d JOIN crm_leads l ON l.id = d.lead_id AND l.workspace_id = d.workspace_id WHERE d.workspace_id = ? AND d.ref_key IN (' . implode(',', array_fill(0, count($keys), '?')) . ') ORDER BY d.id LIMIT 300');
    $q->execute(array_merge([$wid], $keys)); $o = [];
    foreach ($q->fetchAll() as $r) { $see = crm_can_edit($r); $o[$r['ref_key']][] = ['id' => (int)$r['id'], 'lead' => $see ? (int)$r['lead_id'] : 0, 't' => $see ? ((string)$r['our_ref'] !== '' ? (string)$r['our_ref'] : (string)$r['title']) : '', 'n' => $see ? (string)$r['name'] : '']; }
    return $o;
}

/** صفقات العميل كما تعرضها نافذته */
function opp_list(int $leadId): array
{
    $wid = (int)ws('id'); $D = crm_deals($leadId); $dp = opp_dups($wid, array_column($D, 'ref_key'));
    return array_map(function ($d) use ($dp) {
        $x = array_values(array_filter($dp[(string)$d['ref_key']] ?? [], function ($r) use ($d) { return $r['id'] !== $d['id']; }));
        return ['id' => $d['id'], 'title' => (string)$d['title'], 'value' => $d['value'], 'status' => (string)$d['status'], 'close' => (string)($d['close_at'] ?? ''), 'ref' => (string)$d['ref'], 'our' => (string)$d['our_ref'], 'note' => (string)$d['note'], 'phase' => (string)$d['phase'], 'end' => $d['closed_at'] && $d['status'] !== 'open' ? fmt_date((string)$d['closed_at'], 'd/m/Y') : '', 'dup' => array_slice($x, 0, 3)];
    }, $D);
}

/** فرص جهات الاتصال الأخرى في الشركة نفسها، مما يراه هذا العضو */
function opp_siblings(array $l): array
{
    $co = mb_strtolower(trim((string)$l['company'])); $cid = (int)$l['company_id']; if (mb_strlen($co) < 2 && !$cid) return [];
    $w = []; $a = [(int)ws('id'), (int)$l['id']]; if ($cid) { $w[] = 'l.company_id = ?'; $a[] = $cid; } if (mb_strlen($co) > 1) { $w[] = 'l.company = ?'; $a[] = trim((string)$l['company']); }
    $q = db()->prepare("SELECT d.title, d.value, d.status, d.our_ref, l.id lead_id, l.name, l.owner_id FROM crm_deals d JOIN crm_leads l ON l.id = d.lead_id AND l.workspace_id = d.workspace_id WHERE d.workspace_id = ? AND l.id <> ? AND (" . implode(' OR ', $w) . ") ORDER BY d.status = 'open' DESC, d.id DESC LIMIT 60"); $q->execute($a);
    return array_slice(array_map(function ($r) { return ['title' => (string)$r['title'], 'value' => (float)$r['value'], 'status' => (string)$r['status'], 'our' => (string)$r['our_ref'], 'lead' => (int)$r['lead_id'], 'n' => (string)$r['name']]; }, array_values(array_filter($q->fetchAll(), 'crm_can_edit'))), 0, 20);
}

const OPP_MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12, 'يناير' => 1, 'فبراير' => 2, 'مارس' => 3, 'أبريل' => 4, 'إبريل' => 4, 'ابريل' => 4, 'مايو' => 5, 'يونيو' => 6, 'يوليو' => 7, 'أغسطس' => 8, 'اغسطس' => 8, 'سبتمبر' => 9, 'أكتوبر' => 10, 'اكتوبر' => 10, 'نوفمبر' => 11, 'ديسمبر' => 12];
/** التواريخ المكتوبة في نص: [['d' => 'Y-m-d', 't' => الجملة]]. اليوم قبل الشهر، والتاريخ بلا سنة يُحسب أقرب ما يكون إلى $base */
function opp_dates(string $text, string $base): array
{
    $text = strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']); $o = [];
    $mn = implode('|', array_map(function ($m) { return preg_match('/^[a-z]/', $m) ? $m . '[a-z]*' : $m; }, array_keys(OPP_MONTHS)));
    foreach (preg_split('/[\r\n]+|(?<=[.!?؟;؛])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $s) {
        if (!preg_match_all('~(?<![\d/.\-])(?:(\d{4})-(\d{1,2})-(\d{1,2})|(\d{1,2})([/.\-])(\d{1,2})\5(\d{4}|\d{2})|(\d{1,2})(?:st|nd|rd|th)?[\s\-/]*(' . $mn . ')\b[\s\-/,]*(\d{4}|\d{2}(?!\d|:))?)(?![\d/\-])~iu', $s, $M, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL)) continue;
        foreach ($M as $m) {
            if ($m[1] !== null) [$y, $mo, $d] = [(int)$m[1], (int)$m[2], (int)$m[3]];
            elseif ($m[4] !== null) { [$d, $mo, $y] = [(int)$m[4], (int)$m[6], (int)$m[7]]; if ($mo > 12 && $d <= 12) [$d, $mo] = [$mo, $d]; }
            else { $k = mb_strtolower($m[9]); $d = (int)$m[8]; $mo = OPP_MONTHS[$k] ?? OPP_MONTHS[substr($k, 0, 3)] ?? 0; $y = ($m[10] ?? '') !== '' && $m[10] !== null ? (int)$m[10] : 0;
                if (!$y) { $by = (int)substr($base, 0, 4); $bt = strtotime($base); $best = null; foreach ([$by - 1, $by, $by + 1] as $c) { if (!checkdate($mo ?: 1, $d ?: 1, $c)) continue; $df = abs(strtotime(sprintf('%04d-%02d-%02d', $c, $mo, $d)) - $bt); if ($best === null || $df < $best) { $best = $df; $y = $c; } } } }
            if ($y < 100) $y += 2000; if ($y < 2015 || $y > 2045 || !$mo || !checkdate($mo, $d, $y)) continue;
            $o[] = ['d' => sprintf('%04d-%02d-%02d', $y, $mo, $d), 't' => mb_strimwidth(trim((string)preg_replace('/\s+/u', ' ', $s)), 0, 160, '…')];
        }
    }
    return $o;
}

/** المواعيد المكتوبة في ملاحظات العميل وفرصه ولم تصبح مهام بعد */
function opp_note_dates(array $l, array $deals): array
{
    $wid = (int)ws('id'); $id = (int)$l['id']; $today = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d'); $R = [];
    $q = db()->prepare("SELECT body, created_at FROM crm_acts WHERE workspace_id = ? AND lead_id = ? AND kind = 'note' ORDER BY id DESC LIMIT 60"); $q->execute([$wid, $id]);
    foreach ($q->fetchAll() as $a) { $a['body'] = crm_act_tr((string)$a['body']); if (mb_strpos((string)$a['body'], '💼') === 0) continue; $on = substr((string)$a['created_at'], 0, 10);
        foreach (opp_dates((string)$a['body'], $on) as $x) if ($x['d'] > $on && $x['d'] >= date('Y-m-d', strtotime($today . ' -60 days'))) $R[] = $x + ['f' => '']; } // ما كُتب بعد وقوعه وصف لا موعد
    foreach ($deals as $d) if ($d['note'] !== '' && $d['status'] === 'open') foreach (opp_dates($d['note'], $today) as $x) if ($x['d'] >= date('Y-m-d', strtotime($today . ' -365 days'))) $R[] = $x + ['f' => $d['our'] !== '' ? $d['our'] : $d['title']];
    if (!$R) return [];
    $q = db()->prepare('SELECT title FROM crm_tasks WHERE workspace_id = ? AND lead_id = ?'); $q->execute([$wid, $id]); $has = array_flip($q->fetchAll(PDO::FETCH_COLUMN)); $o = [];
    foreach ($R as $x) if ($x['d'] <= date('Y-m-d', strtotime($today . ' +730 days')) && !isset($has[$x['t']])) $o[$x['d'] . $x['t']] = $x + ['old' => $x['d'] < $today, 's' => implode('/', array_reverse(explode('-', $x['d']))), 'k' => substr(sha1($id . $x['d'] . $x['t']), 0, 12)];
    usort($o, function ($a, $b) { return [$a['old'], $a['d']] <=> [$b['old'], $b['d']]; }); return array_slice($o, 0, 6);
}

/** نقل صفقة إلى عميل آخر مع قيمتها، ويُسجَّل النقل في الملفين */
function opp_move(array $from, array $to, array $deal): void
{
    $wid = (int)ws('id'); $f = (int)$from['id']; $t = (int)$to['id']; crm_past_sale($to, (float)$deal['value'], (string)$deal['status']);
    db()->prepare('UPDATE crm_deals SET lead_id = ?, owner_id = COALESCE(?, owner_id) WHERE id = ? AND workspace_id = ? AND lead_id = ?')->execute([$t, (int)$to['owner_id'] ?: null, (int)$deal['id'], $wid, $f]);
    crm_act_add($f, 'note', note('نُقلت الصفقة «%1$s» إلى العميل «%2$s».', note_raw((string)$deal['title']), note_raw((string)$to['name']))); crm_act_add($t, 'note', note('نُقلت إليه الصفقة «%1$s» من العميل «%2$s».', note_raw((string)$deal['title']), note_raw((string)$from['name'])));
    if (!crm_deals($f)) db()->prepare('UPDATE crm_leads SET deal_value = NULL WHERE id = ? AND workspace_id = ?')->execute([$f, $wid]); crm_deals_rollup($f); crm_deals_rollup($t); log_activity('crm.deal_move', $f . ' → ' . $t);
}
