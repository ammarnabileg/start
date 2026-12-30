<?php
/** ملخص طلبات التسعير: من وصله كل طلب ومن ردّ، في جدول مفهرس، فلا تُقرأ نصوص كل الطلبات عند كل فتح للصفحة */
function vendors_db13(): void
{
    vendors_db12(); if (setting('vendors_db_v15', '') === '1') return;
    ai_lock('vendors_db', 0, 20); unset($GLOBALS['__settings']); if (setting('vendors_db_v15', '') === '1') { ai_unlock('vendors_db', 0); return; } // طلبان معًا بعد التحديث: ينتظر الثاني اكتمال الأول
    $has = function (string $t, string $k): bool { $q = db()->prepare('SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1'); $q->execute([$t, $k]); return (bool)$q->fetchColumn(); };
    db()->exec('CREATE TABLE IF NOT EXISTS vendor_rfq_co (rfq_id INT UNSIGNED NOT NULL, vendor_id INT UNSIGNED NOT NULL, workspace_id INT UNSIGNED NOT NULL, ok TINYINT(1) NOT NULL DEFAULT 0, reply VARCHAR(10) NOT NULL DEFAULT \'\', award TINYINT(1) NOT NULL DEFAULT 0, PRIMARY KEY (rfq_id, vendor_id), INDEX wv (workspace_id, vendor_id)) DEFAULT CHARSET=utf8mb4');
    if (!$has('vendor_rfqs', 'wi')) db()->exec('ALTER TABLE vendor_rfqs ADD COLUMN idx TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN brief MEDIUMTEXT NULL, ADD INDEX wi (workspace_id, idx)');
    if (!$has('vendor_contacts', 'wv')) db()->exec('ALTER TABLE vendor_contacts ADD INDEX wv (workspace_id, vendor_id)');
    if (!$has('vendors', 'wd')) db()->exec('ALTER TABLE vendors ADD INDEX wd (workspace_id, domain)');
    save_setting('vendors_db_v15', '1'); ai_unlock('vendors_db', 0);
}
/** تغيّرت بنود الطلب أو ردوده: يُحسب ملخصه من جديد عند أول قراءة. يُستدعى بعد كل كتابة، وداخل معاملتها إن وُجدت */
function vendors_rfq_dirty(int $rid): void
{
    if (setting('vendors_db_v15', '') === '1') db()->prepare('UPDATE vendor_rfqs SET idx = 0 WHERE id = ?')->execute([$rid]);
}
/** أقل عرض مسجّل بعملته، أو null إن اختلفت العملات */
function vendors_rfq_best(array $rs): ?array
{
    $b = null; $curs = [];
    foreach ($rs as $x) { if (($x['reply'] ?? '') !== 'replied' || !isset($x['price']) || $x['price'] === '') continue; $curs[(string)($x['cur'] ?? 'SAR') ?: 'SAR'] = 1; $v = (float)$x['price']; if ($b === null || $v < $b['v']) $b = ['v' => $v, 'cur' => (string)($x['cur'] ?? ''), 'name' => (string)($x['name'] ?? '')]; }
    return count($curs) > 1 ? null : $b;
}
/** يكمل ملخصات الطلبات التي تغيّرت. أول مرة بعد الترقية يحسبها كلها على دفعات */
function vendors_rfq_sync(int $wid): void
{
    $pdo = db(); if ($pdo->inTransaction()) return;
    for ($g = 0; $g < 200; $g++) {
        $q = $pdo->prepare('SELECT id FROM vendor_rfqs WHERE workspace_id = ? AND idx = 0 ORDER BY id LIMIT 50'); $q->execute([$wid]); $ids = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)); if (!$ids) return;
        $pdo->beginTransaction();
        try {
            $in = implode(',', $ids); $rows = $pdo->query("SELECT id, items, results FROM vendor_rfqs WHERE id IN ($in) ORDER BY id FOR UPDATE")->fetchAll(); $v = []; $up = $pdo->prepare('UPDATE vendor_rfqs SET brief = ?, idx = 1 WHERE id = ?');
            foreach ($rows as $r) { $rid = (int)$r['id']; $rs = array_values(array_filter(json_decode((string)$r['results'], true) ?: [], 'is_array')); $names = []; $rep = 0; $win = ''; $more = 0;
                foreach ($rs as $c) { $names[] = (string)($c['name'] ?? ''); $ry = (string)($c['reply'] ?? ''); $aw = empty($c['award']) ? 0 : 1; if ($ry === 'replied') $rep++; if ($aw) { if ($win === '') $win = (string)($c['name'] ?? ''); else $more = ($more ?? 0) + 1; } if ((int)($c['id'] ?? 0)) array_push($v, $rid, (int)$c['id'], $wid, empty($c['ok']) ? 0 : 1, mb_substr($ry, 0, 10), $aw); }
                $up->execute([json_encode(['items' => count(json_decode((string)$r['items'], true) ?: []), 'names' => $names, 'replied' => $rep, 'best' => vendors_rfq_best($rs), 'win' => $win . ($more ? ' +' . $more : '')], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $rid]); }
            $pdo->exec("DELETE FROM vendor_rfq_co WHERE rfq_id IN ($in)");
            foreach (array_chunk($v, 6 * 500) as $p) $pdo->prepare('REPLACE INTO vendor_rfq_co (rfq_id, vendor_id, workspace_id, ok, reply, award) VALUES ' . implode(',', array_fill(0, count($p) / 6, '(?,?,?,?,?,?)')))->execute($p);
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('rfq summary: ' . $e->getMessage()); return; }
    }
}
/** لكل شركة: كم طلبًا وصلها، وكم ردّت، وكم رُسّي عليها، وآخر طلب */
function vendors_rfq_stats(int $wid): array
{
    vendors_rfq_sync($wid); $o = [];
    $q = db()->prepare("SELECT c.vendor_id, COUNT(*) n, SUM(c.reply = 'replied') r, SUM(c.award) w, MAX(r.created_at) at FROM vendor_rfq_co c JOIN vendor_rfqs r ON r.id = c.rfq_id WHERE c.workspace_id = ? AND c.ok = 1 GROUP BY c.vendor_id"); $q->execute([$wid]);
    foreach ($q->fetchAll() as $x) $o[(int)$x['vendor_id']] = ['n' => (int)$x['n'], 'r' => (int)$x['r'], 'w' => (int)$x['w'], 'at' => (string)$x['at']];
    return $o;
}

/** مزامنة دور عدة شركات باستعلام واحد، وتحديث ما تغيّر فقط (القاعدة نفسها في vendors_roles_sync) */
function vendors_roles_many(array $ids): void
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); $set = [];
    foreach (array_chunk($ids, 500) as $ch) { $in = implode(',', $ch);
        foreach (db()->query("SELECT v.id, v.services, v.is_vendor, v.is_dist, (SELECT COUNT(*) FROM vendor_links WHERE dist_id = v.id) asd, (SELECT COUNT(*) FROM vendor_links WHERE vendor_id = v.id) asv FROM vendors v WHERE v.id IN ($in)")->fetchAll() as $x) {
            $v = count(json_decode((string)$x['services'], true) ?: []) || (int)$x['asv'] ? 1 : 0; $d = (int)$x['asd'] ? 1 : 0; if (!$v && !$d) continue; if ($v !== (int)$x['is_vendor'] || $d !== (int)$x['is_dist']) $set["$v,$d"][] = (int)$x['id']; } }
    foreach ($set as $k => $l) { [$v, $d] = explode(',', $k); db()->exec("UPDATE vendors SET is_vendor = $v, is_dist = $d WHERE id IN (" . implode(',', $l) . ')'); }
}
/** نقل عدة شركات إلى السلة باستعلامات ثابتة العدد لكل 100 شركة. يُستدعى داخل معاملة، ويعيد [رقم الشركة => رقمها في السلة] */
function vendors_trash_vendors(int $wid, array $ids, int $uid): array
{
    $pdo = db(); $ids = array_values(array_unique(array_filter(array_map('intval', $ids)))); $all = function (string $sql) use ($pdo) { return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }; $out = []; $near = [];
    foreach (array_chunk($ids, 100) as $ch) {
        $in = implode(',', $ch); $rows = $all("SELECT * FROM vendors WHERE workspace_id = $wid AND id IN ($in) ORDER BY id FOR UPDATE"); if (!$rows) continue; $in = implode(',', array_map('intval', array_column($rows, 'id'))); $pp = []; $lk = [];
        foreach ($all("SELECT * FROM vendor_contacts WHERE vendor_id IN ($in)") as $c) $pp[(int)$c['vendor_id']][] = $c;
        foreach ($all("SELECT vendor_id, dist_id, created_at FROM vendor_links WHERE vendor_id IN ($in) OR dist_id IN ($in)") as $l) { $a = (int)$l['vendor_id']; $b = (int)$l['dist_id']; $lk[$a][] = $l; if ($b !== $a) $lk[$b][] = $l; $near[$a] = $near[$b] = 1; }
        $v = []; foreach ($rows as $r) { $i = (int)$r['id']; array_push($v, $wid, 'vendor', $i, mb_substr((string)$r['name'], 0, 255), json_encode(['row' => $r, 'vendor_contacts' => $pp[$i] ?? [], 'vendor_links' => $lk[$i] ?? []], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), $uid ?: null); }
        $pdo->prepare('INSERT INTO vendor_trash (workspace_id, kind, ref_id, name, data, deleted_by) VALUES ' . implode(',', array_fill(0, count($rows), '(?,?,?,?,?,?)')))->execute($v);
        foreach ($all("SELECT MAX(id) id, ref_id FROM vendor_trash WHERE workspace_id = $wid AND kind = 'vendor' AND ref_id IN ($in) GROUP BY ref_id") as $t) $out[(int)$t['ref_id']] = (int)$t['id'];
        $pdo->exec("DELETE FROM vendor_links WHERE vendor_id IN ($in) OR dist_id IN ($in)"); $pdo->exec("DELETE FROM vendor_contacts WHERE vendor_id IN ($in)"); $pdo->exec("DELETE FROM vendors WHERE workspace_id = $wid AND id IN ($in)");
    }
    vendors_roles_many(array_diff(array_keys($near), array_keys($out))); return $out;
}

/** ما تغيّر في حفظ الشركة، مختصرًا لسجل النشاط: «st:potential>active · f:phone,email» */
function vendors_log_diff(?array $old, array $new): string
{
    if (!$old) return 'new'; $f = []; $o = [];
    foreach ($new as $k => $v) { if ((string)($old[$k] ?? '') === (string)$v || ($k === 'services' && vendors_svc_names($old[$k] ?? '') === vendors_svc_names($v))) continue; if ($k === 'status') $o[] = 'st:' . $old[$k] . '>' . $v; else $f[] = $k; }
    if ($f) $o[] = 'f:' . implode(',', $f); return implode(' · ', $o);
}
/** سجل نشاط شركة أو طلب تسعير، الأحدث أولًا: [الوقت، من، ماذا] */
function vendors_activity(int $wid, string $kind, int $id): array
{
    $rfq = $kind === 'r'; $act = $rfq ? ['rfq_send', 'rfq_status', 'rfq_reply', 'rfq_award', 'rfq_quote', 'rfq_restore'] : ['save', 'contact', 'link', 'unlink', 'restore', 'bulk'];
    $q = db()->prepare("SELECT a.action, a.details, a.created_at, u.name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.workspace_id = ? AND a.action IN ('vendors." . implode("','vendors.", $act) . "') AND (a.details = ? OR CONCAT(' ', REPLACE(a.details, ',', ' '), ' ') LIKE ?) ORDER BY a.id DESC LIMIT 60"); $q->execute([$wid, (string)$id, '% #' . $id . ' %']); $rows = $q->fetchAll();
    $sn = vendors_st_names() + ['waiting' => t('بانتظار الردود'), 'quoted' => t('وصلت عروض'), 'won' => t('تمت الترسية'), 'lost' => t('لم تُرسَ'), 'closed' => t('مغلق'), 'replied' => t('ردّ بعرض'), 'declined' => t('اعتذر'), '' => t('لم يردّ')];
    $fn = ['brief' => t('نبذة عن الشركة'), 'name' => t('اسم الشركة'), 'domain' => t('الدومين'), 'email' => t('الإيميل'), 'phone' => t('الهاتف'), 'country' => t('الدولة'), 'city' => t('المدينة'), 'services' => t('الخدمات والمنتجات'), 'rating' => t('التقييم'), 'notes' => t('ملاحظات')]; $sep = lang() === 'en' ? ', ' : '، ';
    $names = []; if ($rfq) { $n = db()->prepare('SELECT results FROM vendor_rfqs WHERE id = ? AND workspace_id = ?'); $n->execute([$id, $wid]); foreach (json_decode((string)$n->fetchColumn(), true) ?: [] as $c) $names[(string)($c['id'] ?? '')] = (string)($c['name'] ?? ''); }
    $st = function (string $x) use ($sn): string { [$a, $b] = explode('>', $x . '>'); return t('تغيير الحالة من «%1$s» إلى «%2$s»', $sn[$a] ?? $a, $sn[$b] ?? $b); };
    return array_map(function ($r) use ($st, $sn, $fn, $sep, $names) {
        $p = explode(' · ', (string)$r['details']); $k = substr((string)$r['action'], 8); $w = [];
        if ($k === 'save') { foreach (array_slice($p, 1) as $x) { if ($x === 'new') $w[] = t('إضافة الشركة'); elseif (strncmp($x, 'st:', 3) === 0) $w[] = $st(substr($x, 3)); elseif (strncmp($x, 'f:', 2) === 0) $w[] = t('تعديل: %s', implode($sep, array_map(function ($f) use ($fn) { return $fn[$f] ?? $f; }, explode(',', substr($x, 2))))); } if (!$w) $w[] = t('حفظ بيانات الشركة'); }
        elseif ($k === 'contact') $w[] = t('حفظ شخص التواصل «%s»', $p[1] ?? '');
        elseif ($k === 'link' || $k === 'unlink') $w[] = t($k === 'link' ? 'ربط: %s' : 'إزالة الربط: %s', (string)end($p));
        elseif ($k === 'bulk') $w[] = ($p[1] ?? '') === 'status' ? t('تغيير الحالة إلى «%s» مع شركات أخرى', $sn[$p[2] ?? ''] ?? ($p[2] ?? '')) : t(($p[1] ?? '') === 'svc' ? 'إضافة خدمة «%s» مع شركات أخرى' : 'ربط بالمورد «%s» مع شركات أخرى', $p[2] ?? '');
        elseif ($k === 'restore' || $k === 'rfq_restore') $w[] = t('استعادة من المحذوفات');
        elseif ($k === 'rfq_send') $w[] = t('إرسال الطلب. الشركات التي وصلها: %s', $p[0]);
        elseif ($k === 'rfq_status') $w[] = $st($p[1] ?? '');
        else { $c = $names[$p[1] ?? ''] ?? ''; if ($k === 'rfq_award') $w[] = t(($p[2] ?? '') === '1' ? 'ترسية الطلب على «%s»' : 'إلغاء الترسية على «%s»', $c); elseif ($k === 'rfq_quote') $w[] = t('حفظ عرض «%s»', $c);
            else foreach (array_slice($p, 2) as $x) { [$f, $v] = explode(':', $x, 2) + [1 => '']; $w[] = $f === 'price' ? t('تسجيل سعر «%1$s»: %2$s', $c, $v === '' ? '-' : $v) : ($f === 'lead' ? t('تسجيل مدة توريد «%1$s»: %2$s', $c, $v === '' ? '-' : $v) : t('تسجيل رد «%1$s»: %2$s', $c, $sn[$v] ?? $v)); } }
        return ['at' => (string)$r['created_at'], 'who' => (string)$r['name'], 't' => implode($sep, $w)];
    }, $rows);
}
