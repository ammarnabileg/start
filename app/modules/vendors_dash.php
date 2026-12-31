<?php
/** لوحة الموردين: ما يحتاج الانتباه، والخريطة، والاعتماد على مورد واحد، والتوفير، والأكثر فوزًا، والمقارنة، ودمج المكرر */

/** ما يحتاج تصرفًا الآن: [النوع، النص، رقم الشركة، رقم الطلب]. الأهم أولًا */
function vdb_attention(int $wid, bool $mgr, bool $rfq): array
{
    $o = []; $day = vendors_today();
    if (can('vendors.edit')) { $q = db()->prepare("SELECT l.vendor_id, v.name FROM vendor_pub l JOIN vendors v ON v.id = l.vendor_id AND v.workspace_id = l.workspace_id WHERE l.workspace_id = ? AND l.kind = 'up' AND l.sent_at IS NOT NULL AND l.revoked_at IS NULL ORDER BY l.sent_at LIMIT 10"); $q->execute([$wid]); foreach ($q->fetchAll() as $x) $o[] = ['k' => 'ask', 'vid' => (int)$x['vendor_id'], 't' => t('أرسلت «%1$s» بياناتها المحدّثة، وتنتظر اعتمادك', (string)$x['name'])]; }
    if ($rfq) {
        if ($mgr) { $q = db()->prepare("SELECT a.rfq_id, r.title, u.name FROM vendor_rfq_ask a JOIN vendor_rfqs r ON r.id = a.rfq_id AND r.workspace_id = a.workspace_id LEFT JOIN users u ON u.id = a.user_id WHERE a.workspace_id = ? AND a.state = 'wait' ORDER BY a.created_at LIMIT 10"); $q->execute([$wid]);
            foreach ($q->fetchAll() as $x) $o[] = ['k' => 'ask', 'rid' => (int)$x['rfq_id'], 't' => t('«%1$s» تنتظر اعتمادك. طلبه %2$s', vdb_title($x['title'], (int)$x['rfq_id']), (string)$x['name'])]; }
        $q = db()->prepare("SELECT q.rfq_id, r.title, COUNT(DISTINCT q.vendor_id) n FROM vendor_rfq_quotes q JOIN vendor_rfqs r ON r.id = q.rfq_id AND r.workspace_id = q.workspace_id WHERE q.workspace_id = ? AND q.created_at > NOW() - INTERVAL 7 DAY AND r.status IN ('waiting', 'quoted') GROUP BY q.rfq_id, r.title ORDER BY MAX(q.created_at) DESC LIMIT 10"); $q->execute([$wid]);
        foreach ($q->fetchAll() as $x) $o[] = ['k' => 'new', 'rid' => (int)$x['rfq_id'], 't' => (int)$x['n'] === 1 ? t('وصل عرض جديد على «%s» هذا الأسبوع', vdb_title($x['title'], (int)$x['rfq_id'])) : t('وصلت عروض جديدة على «%1$s» هذا الأسبوع: %2$s', vdb_title($x['title'], (int)$x['rfq_id']), (int)$x['n'])];
        $q = db()->prepare("SELECT id, title, deadline FROM vendor_rfqs WHERE workspace_id = ? AND status IN ('waiting', 'quoted') AND deadline <> '' AND created_at > NOW() - INTERVAL 180 DAY ORDER BY id DESC LIMIT 500"); $q->execute([$wid]); $now = (int)str_replace('-', '', $day); $soon = (int)date('Ymd', strtotime($day . ' +3 days')); $l = [];
        foreach ($q->fetchAll() as $x) { $d = vendors_deadline_key((string)$x['deadline']); if ($d <= $soon && $d > (int)date('Ymd', strtotime($day . ' -30 days'))) $l[] = [$d, $x]; }
        usort($l, function ($a, $b) { return $b[0] <=> $a[0]; });
        foreach (array_slice($l, 0, 10) as [$d, $x]) $o[] = ['k' => 'late', 'rid' => (int)$x['id'], 't' => t($d < $now ? 'انتهى موعد «%1$s» في %2$s دون ترسية' : 'يقترب موعد «%1$s»: %2$s', vdb_title($x['title'], (int)$x['id']), preg_replace('/(\d{4})(\d\d)(\d\d)/', '$1-$2-$3', (string)$d))];
    }
    $q = db()->prepare('SELECT d.title, d.expires, v.id, v.name FROM vendor_docs d JOIN vendors v ON v.id = d.vendor_id AND v.workspace_id = d.workspace_id WHERE d.workspace_id = ? AND d.expires IS NOT NULL AND d.expires <= DATE_ADD(?, INTERVAL 30 DAY) ORDER BY d.expires LIMIT 10'); $q->execute([$wid, $day]);
    foreach ($q->fetchAll() as $x) $o[] = ['k' => 'doc', 'vid' => (int)$x['id'], 't' => t($x['expires'] < $day ? 'انتهى «%1$s» لشركة «%2$s» في %3$s' : 'ينتهي «%1$s» لشركة «%2$s» في %3$s', (string)$x['title'], (string)$x['name'], (string)$x['expires'])];
    return $o;
}
function vdb_title($t, int $id): string { return trim((string)$t) !== '' ? (string)$t : '#' . $id; }

/** خدمات لا يقدّمها إلا مورد واحد نتعامل معه أو نقيّمه. الموقوف لا يُحسب */
function vdb_risk(array $vs): array
{
    $by = []; foreach ($vs as $v) { if ($v['status'] === 'paused') continue; foreach (array_unique(array_map(function ($s) { return trim((string)$s); }, vendors_svc_names($v['services']))) as $s) if ($s !== '') $by[mb_strtolower($s, 'UTF-8')][(int)$v['id']] = [$s, (string)$v['name'], (string)$v['status']]; }
    $o = []; foreach ($by as $l) if (count($l) === 1) { $id = array_key_first($l); $o[] = ['s' => $l[$id][0], 'id' => $id, 'n' => $l[$id][1], 'on' => $l[$id][2] === 'active']; }
    usort($o, function ($a, $b) { return [$b['on'], $a['n'], $a['s']] <=> [$a['on'], $b['n'], $b['s']]; }); return $o;
}

/** فرق المبلغ المُرسى عن متوسط العروض الكاملة لكل طلب، بعملة المقارنة. طلب بعرض واحد أو بعملة بلا سعر صرف لا يُحسب */
function vdb_savings(int $wid): array
{
    $set = vrq_set($wid); $q = db()->prepare("SELECT id, title, items, results FROM vendor_rfqs WHERE workspace_id = ? AND status = 'won' ORDER BY id DESC LIMIT 200"); $q->execute([$wid]); $rs = $q->fetchAll(); $ln = []; $o = []; $sum = 0.0; $base = 0.0;
    if ($rs) { $q = db()->prepare('SELECT rfq_id, vendor_id, items, cur FROM vendor_rfq_quotes WHERE workspace_id = ? AND rfq_id IN (' . implode(',', array_map('intval', array_column($rs, 'id'))) . ') ORDER BY id DESC'); $q->execute([$wid]);
        foreach ($q->fetchAll() as $x) if (!isset($ln[$x['rfq_id']][$x['vendor_id']])) $ln[$x['rfq_id']][$x['vendor_id']] = [array_values(array_filter(json_decode((string)$x['items'], true) ?: [], function ($l) { return ($l['p'] ?? '') !== ''; })), strtoupper((string)$x['cur']) ?: 'SAR']; }
    foreach ($rs as $r) { $all = json_decode((string)$r['items'], true) ?: []; $full = []; $paid = 0.0; $ok = true; $won = 0;
        foreach (json_decode((string)$r['results'], true) ?: [] as $c) { $id = (int)($c['id'] ?? 0); [$l, $lc] = $ln[$r['id']][$id] ?? [[], 'SAR']; $k = $set['rates'][strtoupper((string)($c['cur'] ?? '')) ?: 'SAR'] ?? 0; $p = ($c['reply'] ?? '') === 'replied' && (float)($c['price'] ?? 0) > 0 && $k ? (float)$c['price'] * $k : 0.0;
            if ($p && (!$l || count(array_intersect(vrq_items_of($all, $c), array_column($l, 'i'))) >= count(vrq_items_of($all, $c)))) $full[] = $p;
            if (empty($c['award'])) continue; $won++; if (empty($c['awd'])) { if ($p) $paid += $p; else $ok = false; continue; }
            $s = vendors_q_sum($all, array_filter($l, function ($x) use ($c) { return in_array((int)$x['i'], $c['awd'], true); }), $lc); $k = $set['rates'][$lc] ?? 0; if ($s === null || !$k) $ok = false; else $paid += $s * $k; }
        if (!$ok || !$won || !$paid || count($full) < 2) continue; $avg = array_sum($full) / count($full); $sum += $avg - $paid; $base += $avg; $o[] = ['rid' => (int)$r['id'], 't' => vdb_title($r['title'], (int)$r['id']), 'paid' => round($paid, 2), 'avg' => round($avg, 2), 'd' => round($avg - $paid, 2)]; }
    usort($o, function ($a, $b) { return $b['d'] <=> $a['d']; });
    return ['cur' => $set['base'], 'n' => count($o), 'sum' => round($sum, 2), 'pct' => $base > 0 ? round($sum * 100 / $base, 1) : 0, 'top' => array_slice($o, 0, 5)];
}

/** شركات يبدو أنها واحدة: الدومين أو البريد أو الهاتف أو الاسم نفسه بعد حذف «شركة» وLtd وما شابه */
function vdb_name_key(string $n): string
{
    $n = mb_strtolower(strtr($n, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ـ' => '', '&' => ' and ']), 'UTF-8'); $n = preg_replace('/[\x{064B}-\x{0652}]/u', '', $n);
    $n = preg_replace('/(?<![\p{L}\d])(شركه|مؤسسه|مجموعه|المحدوده|ذ\s*م\s*م|co|company|corp|corporation|inc|ltd|limited|llc|l\.l\.c|est|establishment|group|the|and)(?![\p{L}\d])\.?/u', ' ', $n); $k = preg_replace('/[^\p{L}\d]+/u', '', $n); return mb_strlen($k) >= 3 ? $k : '';
}
function vdb_dups(int $wid, array $vs): array
{
    $no = array_flip((array)(json_decode((string)setting('vendor_nodup_' . $wid, ''), true) ?: [])); $by = []; $nm = []; $o = []; $seen = [];
    foreach ($vs as $v) { $id = (int)$v['id']; $nm[$id] = $v; $d = strtolower(preg_replace('/^www\./i', '', (string)$v['domain'])); $p = preg_replace('/\D/', '', (string)$v['phone']);
        foreach (['domain' => $d, 'email' => mb_strtolower((string)$v['email']), 'phone' => strlen($p) >= 9 ? substr($p, -9) : '', 'name' => vdb_name_key((string)$v['name'])] as $k => $x) if ($x !== '') $by[$k][$x][] = $id; }
    foreach ($by as $k => $g) foreach ($g as $ids) if (count($ids) > 1 && count($ids) <= 6) foreach ($ids as $i => $a) foreach (array_slice($ids, $i + 1) as $b) { $key = min($a, $b) . '-' . max($a, $b); if (isset($no[$key])) continue; $seen[$key][] = $k; }
    foreach ($seen as $key => $why) { [$a, $b] = array_map('intval', explode('-', $key)); $f = function (int $i) use ($nm) { return ['id' => $i, 'n' => (string)$nm[$i]['name'], 'd' => (string)$nm[$i]['domain'], 'c' => (int)$nm[$i]['ppl']]; }; $o[] = ['a' => $f($a), 'b' => $f($b), 'why' => $why]; }
    usort($o, function ($x, $y) { return count($y['why']) <=> count($x['why']); }); return $o;
}
function vdb_nodup(int $wid, int $a, int $b): void { setting_json_edit('vendor_nodup_' . $wid, function (array $l) use ($a, $b) { $k = min($a, $b) . '-' . max($a, $b); if (!in_array($k, $l, true)) $l[] = $k; return array_slice($l, -2000); }); }

/** اللوحة كلها. تُحسب عند فتحها لا مع كل فتح للصفحة */
function vdb_board(int $wid, bool $edit, bool $mgr, bool $rfq): array
{
    $q = db()->prepare('SELECT v.id, v.name, v.domain, v.email, v.phone, v.country, v.services, v.status, (SELECT COUNT(*) FROM vendor_contacts c WHERE c.vendor_id = v.id AND c.workspace_id = v.workspace_id) ppl FROM vendors v WHERE v.workspace_id = ? ORDER BY v.name LIMIT 5000'); $q->execute([$wid]); $vs = $q->fetchAll();
    $map = []; $none = 0; foreach ($vs as $v) { $k = vendors_country_key($v['country']); if ($k === '') { $none++; continue; } $map[$k] = $map[$k] ?? ['k' => $k, 'n' => vendors_country_name($v['country']), 'c' => 0]; $map[$k]['c']++; } usort($map, function ($a, $b) { return [$b['c'], $a['n']] <=> [$a['c'], $b['n']]; });
    $top = []; if ($rfq) { $nm = array_column($vs, 'name', 'id'); foreach (vendors_rfq_stats($wid) as $id => $s) if ($s['w'] && isset($nm[$id])) $top[] = ['id' => $id, 'n' => (string)$nm[$id], 'w' => $s['w'], 'all' => $s['n'], 'r' => $s['r']]; usort($top, function ($a, $b) { return [$b['w'], $a['all']] <=> [$a['w'], $b['all']]; }); }
    $risk = vdb_risk($vs); $dup = $edit ? vdb_dups($wid, $vs) : [];
    return ['total' => count($vs), 'att' => vdb_attention($wid, $mgr, $rfq), 'map' => $map, 'none' => $none, 'risk' => array_slice($risk, 0, 60), 'riskN' => count($risk), 'top' => array_slice($top, 0, 8), 'save' => $rfq ? vdb_savings($wid) : null, 'dup' => array_slice($dup, 0, 30), 'dupN' => count($dup)];
}

/** مقارنة شركتين إلى أربع جنبًا إلى جنب */
function vdb_compare(int $wid, array $ids, bool $rfq): array
{
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, 4); if (count($ids) < 2) return []; if ($rfq) vendors_rfq_sync($wid);
    $q = db()->prepare('SELECT v.*, (SELECT COUNT(*) FROM vendor_contacts c WHERE c.vendor_id = v.id AND c.workspace_id = v.workspace_id) ppl, (SELECT COUNT(*) FROM vendor_docs d WHERE d.vendor_id = v.id AND d.workspace_id = v.workspace_id) docs, (SELECT COUNT(*) FROM vendor_docs d WHERE d.vendor_id = v.id AND d.workspace_id = v.workspace_id AND d.expires < ?) exp FROM vendors v WHERE v.workspace_id = ? AND v.id IN (' . implode(',', $ids) . ')'); $q->execute([vendors_today(), $wid]); $o = []; $st = vendors_st_names();
    foreach ($q->fetchAll() as $v) $o[array_search((int)$v['id'], $ids, true)] = ['id' => (int)$v['id'], 'n' => (string)$v['name'], 'd' => (string)$v['domain'], 'co' => trim(implode(lang() === 'en' ? ', ' : '، ', array_filter([(string)$v['city'], vendors_country_name($v['country'])]))), 'st' => $st[$v['status']] ?? '', 'rt' => (int)$v['rating'], 'sc' => vendors_scores($v['scores'] ?? ''), 'svc' => vendors_svc_names($v['services']), 'ppl' => (int)$v['ppl'], 'docs' => (int)$v['docs'], 'exp' => (int)$v['exp'], 'tm' => vendors_terms($v['terms'] ?? ''), 'pf' => $rfq ? array_diff_key(vendors_perf($wid, (int)$v['id']), ['awards' => 1]) : null];
    ksort($o); return array_values($o);
}

/** يدمج $drop في $keep: بيانات $keep تبقى ويُكمَّل الناقص من الأخرى، وينتقل الأشخاص والموزعون والملاحظات والمستندات والتسعيرات. $drop تبقى في المحذوفات كما كانت. يعيد نص الخطأ أو '' */
function vdb_merge(int $wid, int $keep, int $drop, int $uid): string
{
    if ($keep === $drop) return t('اختر شركتين مختلفتين.'); vendors_rfq_sync($wid); if (!ai_lock('vendor_dom', $wid, 5)) return t('يحفظ زميل شركة أخرى الآن. أعد المحاولة بعد لحظات.');
    $pdo = db(); $all = function (string $s, array $v) use ($pdo) { $q = $pdo->prepare($s); $q->execute($v); return $q->fetchAll(PDO::FETCH_ASSOC); }; $pdo->beginTransaction();
    try {
        $r = array_column($all('SELECT * FROM vendors WHERE workspace_id = ? AND id IN (?, ?) ORDER BY id FOR UPDATE', [$wid, $keep, $drop]), null, 'id'); if (count($r) < 2) { $pdo->rollBack(); return t('لم تعد إحدى الشركتين موجودة. حدّث الصفحة.'); } $a = $r[$keep]; $b = $r[$drop];
        // التسعيرات أولًا: ما يُرسل الآن يوقف الدمج، وطلب وصل الشركتين معًا يبقى كما هو
        $has = $all('SELECT rfq_id, SUM(vendor_id = ?) k, SUM(vendor_id = ?) d FROM vendor_rfq_co WHERE workspace_id = ? AND vendor_id IN (?, ?) GROUP BY rfq_id HAVING d > 0', [$keep, $drop, $wid, $keep, $drop]); $busy = false;
        foreach ($has as $h) { if ((int)$h['k']) continue; $rid = (int)$h['rfq_id'];
            $ed = vendors_rfq_edit($wid, $rid, function (array &$rs) use ($keep, $drop, &$busy) { $n = 0; foreach ($rs as $i => $c) if ((int)($c['id'] ?? 0) === $keep) return false; foreach ($rs as $i => $c) if ((int)($c['id'] ?? 0) === $drop) { if (vendors_rfq_sending($c)) { $busy = true; return false; } $rs[$i]['id'] = $keep; $n++; } return $n > 0; });
            if ($busy) { if ($pdo->inTransaction()) $pdo->rollBack(); return t('يُرسل طلب تسعير إلى إحدى الشركتين الآن. أعد المحاولة بعد انتهائه.'); } if (!$ed) continue;
            foreach (['vendor_rfq_quotes', 'vendor_rfq_pub', 'vendor_deliv'] as $tb) $pdo->prepare("UPDATE $tb SET vendor_id = ? WHERE workspace_id = ? AND rfq_id = ? AND vendor_id = ?")->execute([$keep, $wid, $rid, $drop]);
            foreach ($all('SELECT pick FROM vendor_rfq_ask WHERE rfq_id = ? AND workspace_id = ?', [$rid, $wid]) as $x) { $p = json_decode((string)$x['pick'], true) ?: []; if ((int)($p['cid'] ?? 0) === $drop) $p['cid'] = $keep; if (isset($p['sp'])) $p['sp'] = (object)array_map(function ($c) use ($keep, $drop) { return (int)$c === $drop ? $keep : (int)$c; }, (array)$p['sp']); $pdo->prepare('UPDATE vendor_rfq_ask SET pick = ? WHERE rfq_id = ?')->execute([json_encode($p), $rid]); } }
        $cs = $all('SELECT * FROM vendor_contacts WHERE vendor_id = ? AND workspace_id = ? ORDER BY id', [$drop, $wid]); $ls = $all('SELECT vendor_id, dist_id FROM vendor_links WHERE vendor_id = ? OR dist_id = ?', [$drop, $drop]); $stars = $all('SELECT user_id FROM vendor_stars WHERE vendor_id = ? AND workspace_id = ?', [$drop, $wid]);
        if (!vendors_trash_put($wid, 'vendor', $drop, $uid)) throw new RuntimeException('trash'); // نسخة كاملة تُستعاد من المحذوفات
        $mine = $all('SELECT * FROM vendor_contacts WHERE vendor_id = ? AND workspace_id = ?', [$keep, $wid]); $main = (bool)array_filter(array_column($mine, 'is_main')); $dg = function ($p) { return substr(preg_replace('/\D/', '', (string)$p), -9); };
        foreach ($cs as $c) { $hit = null; foreach ($mine as $m) if (((string)$c['email'] !== '' && mb_strtolower((string)$c['email']) === mb_strtolower((string)$m['email'])) || (strlen($dg($c['phone'])) >= 9 && $dg($c['phone']) === $dg($m['phone']) && mb_strtolower(trim((string)$c['name'])) === mb_strtolower(trim((string)$m['name'])))) { $hit = $m; break; }
            if ($hit) { $u = []; foreach (['title', 'email', 'phone', 'linkedin', 'notes'] as $k) if (trim((string)($hit[$k] ?? '')) === '' && trim((string)($c[$k] ?? '')) !== '') $u[$k] = $c[$k]; if ($u) $pdo->prepare('UPDATE vendor_contacts SET ' . implode(' = ?, ', array_keys($u)) . ' = ? WHERE id = ?')->execute(array_merge(array_values($u), [(int)$hit['id']])); continue; }
            unset($c['id']); $c['vendor_id'] = $keep; if ($main) $c['is_main'] = 0; elseif ((int)$c['is_main']) $main = true; crm_row_in('vendor_contacts', $c, $wid); }
        $sync = []; foreach ($ls as $l) { $v = (int)$l['vendor_id'] === $drop ? $keep : (int)$l['vendor_id']; $d = (int)$l['dist_id'] === $drop ? $keep : (int)$l['dist_id']; if ($v === $d) continue; $pdo->prepare('INSERT IGNORE INTO vendor_links (vendor_id, dist_id) VALUES (?, ?)')->execute([$v, $d]); $sync[$v === $keep ? $d : $v] = 1; }
        foreach (['vendor_notes', 'vendor_docs', 'vendor_pub'] as $tb) $pdo->prepare("UPDATE $tb SET vendor_id = ? WHERE vendor_id = ? AND workspace_id = ?")->execute([$keep, $drop, $wid]);
        foreach ($stars as $s) $pdo->prepare('INSERT IGNORE INTO vendor_stars (user_id, vendor_id, workspace_id) VALUES (?, ?, ?)')->execute([(int)$s['user_id'], $keep, $wid]); $pdo->prepare('DELETE FROM vendor_stars WHERE vendor_id = ? AND workspace_id = ?')->execute([$drop, $wid]);
        $n = []; foreach (['domain', 'country', 'city', 'email', 'phone', 'owner_id', 'scores', 'rating', 'brief'] as $k) $n[$k] = trim((string)$a[$k]) !== '' && (string)$a[$k] !== '0' ? $a[$k] : $b[$k]; if ((string)$a['scores'] === '' && (int)$a['rating']) $n['scores'] = null; $n['rating'] = (int)$n['rating'];
        if (trim((string)$a['country'] . (string)$a['city']) !== '') { $n['country'] = $a['country']; $n['city'] = $a['city']; } // مدينة الأخرى لا تُضاف إلى دولة مختلفة
        $low = []; foreach (array_merge(vendors_svc_names($a['services']), vendors_svc_names($b['services'])) as $s) $low[mb_strtolower($s, 'UTF-8')] = $low[mb_strtolower($s, 'UTF-8')] ?? $s; $n['services'] = json_encode(array_values($low), JSON_UNESCAPED_UNICODE);
        $tg = array_values(array_unique(array_merge(vendors_tag_ids($a['tags']), vendors_tag_ids($b['tags'])))); while (strlen(implode(',', $tg)) > 255) array_pop($tg); $n['tags'] = $tg ? implode(',', $tg) : null;
        $tm = array_filter(vendors_terms($a['terms'])) + array_filter(vendors_terms($b['terms'])); $n['terms'] = $tm ? json_encode($tm, JSON_UNESCAPED_UNICODE) : null;
        $nt = trim((string)$a['notes']); $nb = trim((string)$b['notes']); $n['notes'] = $nb === '' || mb_strpos($nt, $nb) !== false ? ($nt ?: null) : trim($nt . "\n" . $nb); $n['is_vendor'] = (int)$a['is_vendor'] | (int)$b['is_vendor']; $n['is_dist'] = (int)$a['is_dist'] | (int)$b['is_dist'];
        $pdo->prepare('UPDATE vendors SET ' . implode(' = ?, ', array_keys($n)) . ' = ? WHERE id = ? AND workspace_id = ?')->execute(array_merge(array_values($n), [$keep, $wid])); foreach (array_keys($sync + [$keep => 1]) as $s) vendors_roles_sync((int)$s);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('vendor merge: ' . $e->getMessage()); return t('تعذّر الدمج، ولم يتغيّر شيء.'); } finally { ai_unlock('vendor_dom', $wid); }
    log_activity('vendors.merge', '#' . $keep . ' ' . $a['name'] . ' · ' . $b['name']); return '';
}

/** عمليات اللوحة. null إن لم تكن منها */
function vdb_act(string $a, int $wid, int $uid, bool $edit, bool $mgr): ?array
{
    if (!in_array($a, ['d_merge', 'd_nodup'], true)) return null; $i = function ($k) { return (int)(is_scalar($_POST[$k] ?? 0) ? $_POST[$k] ?? 0 : 0); };
    if (!($a === 'd_merge' ? $mgr : $edit)) return ['ok' => false, 'error' => $a === 'd_merge' ? t('يدمج الشركات من يدير الموردين فقط.') : t('دورك يسمح بعرض الموردين فقط. اطلب صلاحية التعديل من مالك الشركة.'), '_c' => 403];
    if ($a === 'd_nodup') { if (!$i('a') || !$i('b')) return ['ok' => false, 'error' => t('طلب غير صحيح.'), '_c' => 422]; vdb_nodup($wid, $i('a'), $i('b')); return ['ok' => true]; }
    $e = vdb_merge($wid, $i('keep'), $i('drop'), $uid); return $e === '' ? ['ok' => true] : ['ok' => false, 'error' => $e, '_c' => 409];
}

function vdb_words(): array
{
    return ['h' => t('لوحة الموردين'), 'close' => t('إغلاق'), 'err' => t('تعذّر التحميل. حاول مرة أخرى.'), 'retry' => t('إعادة المحاولة'), 'att' => t('يحتاج انتباهك'), 'att0' => t('لا شيء يحتاج تصرفًا الآن.'), 'open' => t('فتح'),
        'map' => t('الشركات حسب الدولة'), 'mapN' => t('اضغط دولة لعرض شركاتها.'), 'none' => t('بلا دولة: %s'), 'map0' => t('أضف دولة لكل شركة لتظهر على الخريطة.'),
        'risk' => t('اعتماد على مورد واحد'), 'riskP' => t('خدمات لا يقدّمها إلا مورد واحد. أضف بديلًا قبل أن تحتاج إليه.'), 'risk0' => t('لكل خدمة مسجّلة أكثر من مورد.'),
        'save' => t('التوفير من فرق العروض'), 'saveP' => t('الفرق بين متوسط العروض الكاملة والسعر الذي رسا عليه الطلب. عدد الطلبات المحسوبة: %s. التحويل بأسعار الصرف في إعدادات المقارنة.'), 'save0' => t('يظهر التوفير بعد ترسية طلب وصله عرضان كاملان على الأقل.'), 'avg' => t('متوسط العروض'), 'paid' => t('سعر الترسية'), 'diff' => t('الفرق عن المتوسط'), 'req' => t('طلب التسعير'),
        'top' => t('الأكثر فوزًا'), 'top0' => t('يظهر الفائزون بعد أول ترسية.'), 'wins' => t('فاز بـ %1$s من %2$s'),
        'dup' => t('شركات قد تكون مكررة'), 'dup0' => t('لا توجد شركات مكررة.'), 'why' => ['domain' => t('الدومين نفسه'), 'email' => t('البريد نفسه'), 'phone' => t('الهاتف نفسه'), 'name' => t('الاسم نفسه')], 'ppl' => t('الأشخاص: %s'), 'keep' => t('أبقِ «%s»'), 'not' => t('ليستا مكررتين'), 'mq' => t("تُدمج «%1\$s» في «%2\$s».\nتبقى بيانات «%2\$s» ويُكمَّل الناقص منها، وينتقل إليها الأشخاص والموزعون والملاحظات والمستندات والتسعيرات. الطلب الذي وصل الشركتين معًا يبقى كما هو.\nتبقى «%1\$s» في المحذوفات، واستعادتها لا تعيد ما انتقل من ملاحظات ومستندات وتسعيرات."), 'my' => t('دمج'), 'done' => t('دُمجت الشركتان.'), 'mno' => t('يدمج الشركات من يدير الموردين فقط.'),
        'cmp' => t('مقارنة'), 'dfn' => t('لا فروق بين هذه الشركات'), 'dfo' => t('أظهر الفروق فقط'), 'cmpH' => t('مقارنة الشركات'), 'cmpN' => t('حدّد من شركتين إلى أربع للمقارنة.'), 'more' => t('عرض المزيد'),
        'r' => ['st' => t('الحالة'), 'co' => t('الدولة والمدينة'), 'rt' => t('التقييم'), 'svc' => t('الخدمات والمنتجات'), 'ppl' => t('الأشخاص'), 'sent' => t('طلبات وصلتها'), 'rep' => t('نسبة الرد'), 'hr' => t('متوسط زمن الرد'), 'won' => t('مرات الفوز'), 'on' => t('التسليم في موعده'), 'pay' => t('شروط الدفع'), 'moq' => t('أقل كمية للطلب'), 'docs' => t('المستندات')], 'hrs' => t('%s ساعة'), 'exp' => t('%s منتهية'), 'best' => t('الأفضل')];
}
